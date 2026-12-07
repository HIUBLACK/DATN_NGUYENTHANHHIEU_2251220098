<?php

namespace App\Services;

use App\Support\JobCatalog;

/** Chốt kỹ năng từ claim có bằng chứng, không suy diễn kỹ năng từ điểm embedding. */
class AIJobSkillService
{
    public function resolve(array $analysis, string $source): array
    {
        $required = [];
        $unknown = [];
        $unsupported = false;
        $normalize = app(AIOllamaService::class);
        $normalizedSource = $normalize->normalize($source);
        foreach (['required_skills', 'preferred_skills'] as $section) {
            foreach ($analysis[$section] ?? [] as $claim) {
                if (! str_contains($normalizedSource, $normalize->normalize($claim['evidence']))) {
                    // Kỹ năng chỉ có trong mô tả nhiệm vụ không tự trở thành điều kiện bắt buộc.
                    $unsupported = true;

                    continue;
                }
                $claim = $this->completeSourceClause($claim, $source);
                $skills = JobCatalog::skillsInVerifiedClaims([$claim], true);
                if ($skills->isEmpty()) {
                    $unknown[] = $claim['text'];
                }
                foreach ($skills as $skill) {
                    $required[$skill->id] = $claim + ['skill_id' => $skill->id, 'name' => $skill->name];
                }
            }
        }

        // Bổ sung từ chính yêu cầu gốc bằng tên/alias có biên từ, không suy diễn từ model.
        $sourceIds = JobCatalog::skillsInVerifiedClaims([['text' => $source]], true)->pluck('id')->all();
        $supplemented = [];
        foreach (preg_split('/[\r\n;]+|(?<=[.!?])\s+/u', $source) as $line) {
            $line = $normalize->normalize($line);
            foreach (JobCatalog::skillsInVerifiedClaims([['text' => $line]], true) as $skill) {
                if (isset($required[$skill->id])) {
                    continue;
                }
                $required[$skill->id] = [
                    'text' => $line, 'evidence' => $line,
                    'skill_id' => $skill->id, 'name' => $skill->name,
                    'source' => 'catalog_evidence',
                ];
                $supplemented[] = $skill->id;
            }
        }
        $omitted = array_diff($sourceIds, array_keys($required));
        $state = $required ? 'required' : 'none';
        $rejectedSkills = isset($analysis['rejected_claim_counts'])
            ? ($analysis['rejected_claim_counts']['required_skills'] ?? 0) + ($analysis['rejected_claim_counts']['preferred_skills'] ?? 0)
            : ($analysis['rejected_claim_count'] ?? 0);
        // Claim bị loại không phủ nhận các kỹ năng đã có bằng chứng đầy đủ.
        // Nhưng danh sách rỗng có lỗi không được chuyển thành ngữ nghĩa thuần.
        $explicitAbsence = ! $sourceIds && $this->explicitNoTechnicalSkills($source);
        if ($omitted || (! $required && ! $explicitAbsence && ($unsupported || $rejectedSkills > 0))) {
            $state = 'insufficient';
        }
        // Không chứng nhận rỗng khi nguồn còn yêu cầu kỹ thuật rõ ràng mà model không trả claim.
        // Claim ngoài danh mục đã qua kiểm tra bằng chứng được dùng ngữ nghĩa thuần.
        // Không áp dụng ngoại lệ này khi có lỗi bằng chứng hoặc model bỏ trống toàn bộ.
        if ($state === 'none' && ! $explicitAbsence && ! $unknown && ! $this->verifiedAbsence($analysis, $source)) {
            $state = 'insufficient';
        }
        $analysis['required_skills'] = array_values($required);
        // Giữ key rỗng cho dữ liệu lịch sử; kết quả mới chỉ có một danh sách kỹ năng.
        $analysis['preferred_skills'] = [];
        $analysis['skill_resolution'] = [
            'version' => 'requirements-2', 'state' => $state,
            'resolver_version' => 'requirements-2.4',
            'semantic_only_reason' => $state === 'none'
                ? ($unknown && ! $explicitAbsence ? 'outside_catalog' : 'no_required_skills') : null,
            'supplemented_skill_ids' => $supplemented,
            'unmapped_claims' => $unknown, 'omitted_skill_ids' => array_values($omitted),
        ];

        return $analysis;
    }

    /**
     * Qwen có thể chỉ trả PHP trong câu "Thành thạo PHP và Laravel".
     * Chỉ mở rộng trích dẫn sang chính câu yêu cầu chứa bằng chứng đã xác minh;
     * danh mục tách đủ tên trong câu đó, không bổ sung từ câu khác hoặc từ suy đoán.
     */
    private function completeSourceClause(array $claim, string $source): array
    {
        $normalizer = app(AIOllamaService::class);
        foreach (preg_split('/[\r\n;]+|(?<=[.!?])\s+|\s+(?:nhưng|but)\s+/iu', $source) as $line) {
            $line = $normalizer->normalize($line);
            if ($line !== '' && mb_strlen($line) <= 240
                && str_contains($line, $normalizer->normalize($claim['evidence']))) {
                return ['text' => $line, 'evidence' => $line];
            }
        }

        return $claim;
    }

    /** Chỉ chấp nhận phủ định rõ ràng khi các câu còn lại là yêu cầu chung, không có điều kiện kỹ thuật mâu thuẫn. */
    private function explicitNoTechnicalSkills(string $source): bool
    {
        $found = false;
        foreach (preg_split('/[\r\n;]+|(?<=[.!?])\s+/u', trim($source)) as $line) {
            $line = trim($line, " \t\r\n.-*•");
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:không yêu cầu kỹ năng (?:công nghệ|kỹ thuật)(?: cụ thể)?|no (?:specific )?technical skills (?:are )?required)$/iu', $line)) {
                $found = true;

                continue;
            }
            // Danh sách hẹp; câu kỹ thuật lạ/ngoài danh mục không được bỏ qua chỉ vì có câu phủ định.
            $softSkill = '(?:phân tích vấn đề(?: nghiệp vụ)?|giao tiếp|học hỏi|làm việc nhóm|giải quyết vấn đề)';
            if (! preg_match('/^(?:Tốt nghiệp ngành Công nghệ thông tin(?: hoặc ngành liên quan)?'
                .'|Có (?:khả năng|kỹ năng|tinh thần) '.$softSkill.'(?:(?:,\s*| và )'.$softSkill.')*(?: tốt)?'
                .'|Được đào tạo tại công ty)$/iu', $line)) {
                return false;
            }
        }

        return $found;
    }

    /** Rỗng chỉ hợp lệ khi từng đoạn yêu cầu được giải thích bằng bằng chứng, không chỉ do model bỏ trống. */
    private function verifiedAbsence(array $analysis, string $source): bool
    {
        $normalize = app(AIOllamaService::class);
        $remaining = $normalize->normalize($source);
        if (in_array(mb_strtolower(trim($remaining, " .\t")), ['', 'không có', 'none', 'n/a'], true)) {
            return true;
        }
        foreach (['professional_roles', 'experience_requirements',
            'education_certifications', 'other_requirements'] as $section) {
            foreach ($analysis[$section] ?? [] as $claim) {
                $evidence = $normalize->normalize($claim['evidence']);
                if ($evidence !== '') {
                    $remaining = str_replace($evidence, '', $remaining);
                }
            }
        }
        foreach (preg_split('/[\r\n;]+|(?<=[.!?])\s+/u', $remaining) as $part) {
            if (! preg_match('/[\p{L}\p{N}]/u', $part)) {
                continue;
            }
            if (! preg_match('/^(?:\s*[-*•]?\s*)(?:không yêu cầu kỹ năng|không có kỹ năng bắt buộc|no (?:technical |mandatory )?skills required|được đào tạo tại công ty)/iu', $part)) {
                return false;
            }
        }

        return true;
    }
}
