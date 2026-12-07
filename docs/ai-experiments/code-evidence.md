# Mã nguồn tiêu biểu đang được dùng

Trích trực tiếp bằng Reflection; không sửa thuật toán để làm đẹp thực nghiệm. Prompt/schema thật xem outputs/.

## App\Services\AIOllamaService::sectionLimits

```php
    public function sectionLimits(array $sections): array
    {
        return $sections === self::JOB_SECTIONS
            ? ['required_skills' => 12, 'preferred_skills' => 8, 'professional_roles' => 4,
                'experience_requirements' => 8, 'education_certifications' => 6,
                'responsibilities' => 12, 'other_requirements' => 4]
            : ['technical_skills' => 12, 'professional_roles' => 4, 'work_experience' => 12,
                'education' => 4, 'certifications' => 4, 'projects' => 8, 'professional_summary' => 4];
    }
```

## App\Services\AIOllamaService::validate

```php
    private function validate(mixed $result, string $text, array $sections, bool $legacy = false): array
    {
        // Structured output vẫn phải được kiểm tra lại ở backend trước khi lưu.
        if (! is_array($result) || array_diff(array_keys($result), array_keys($sections))) {
            throw new RuntimeException('invalid_ai_output');
        }
        $rules = [];
        foreach ($sections as $key => $label) {
            $limit = $legacy ? 12 : $this->sectionLimits($sections)[$key];
            $rules[$key] = ['present', 'array', 'max:'.$limit];
            $rules[$key.'.*'] = ['array:text,evidence'];
            $rules[$key.'.*.text'] = ['required', 'string', $sections === self::JOB_SECTIONS ? 'max:160' : 'max:300'];
            $rules[$key.'.*.evidence'] = ['required', 'string', $sections === self::JOB_SECTIONS ? 'max:240' : 'max:600'];
        }
        if (Validator::make($result, $rules)->fails()) {
            throw new RuntimeException('invalid_ai_output');
        }
        // Đối chiếu trích dẫn với CV để loại thông tin không có bằng chứng trong văn bản.
        $rejectedClaims = 0;
        $acceptedClaims = 0;
        foreach ($result as $section => $items) {
            if (! array_is_list($items)) {
                throw new RuntimeException('invalid_ai_output');
            }
            $verified = [];
            foreach ($items as $item) {
                $evidence = $this->normalize($item['evidence']);
                $claim = $this->normalize($item['text']);
                if ($evidence === '' || $claim === '' || ! str_contains($text, $evidence) || ! str_contains($evidence, $claim)) {
                    if ($sections !== self::SECTIONS && $sections !== self::JOB_SECTIONS) {
                        throw new RuntimeException('unsupported_ai_claim');
                    }
                    // Loại hẳn thông tin không có bằng chứng; Job dùng cùng quy tắc an toàn như CV.
                    // Một mục sai không được làm mất các mục khác đã xác minh được.
                    $rejectedClaims++;

                    continue;
                }
                $verified[] = $item;
                $acceptedClaims++;
            }
            $result[$section] = $verified;
        }
        if ($rejectedClaims > 0 && $acceptedClaims === 0) {
            throw new RuntimeException('unsupported_ai_claim');
        }
        if ($sections === self::SECTIONS) {
            $result['rejected_claim_count'] = $rejectedClaims;
        }
        if ($sections === self::JOB_SECTIONS) {
            $result['rejected_claim_count'] = $rejectedClaims;
            $result = $this->classifyJobClaims($result);
        }

        return ['schema_version' => 1, 'extraction_version' => 'coverage-1'] + $result;
    }
```

## App\Services\AISemanticSimilarityService::cosine

```php
    public function cosine(array $first, array $second): float
    {
        $first = $this->normalizeVector($first);
        $second = $this->normalizeVector($second);
        if (count($first) !== count($second)) {
            throw new RuntimeException('embedding_dimension_mismatch');
        }
        $dot = 0.0;
        foreach ($first as $index => $value) {
            $dot += $value * $second[$index];
        }

        return max(-1, min(1, $dot));
    }
```

## App\Services\AISemanticSimilarityService::meanVector

```php
    private function meanVector(array $vectors, array $chunks): array
    {
        $mean = array_fill(0, count($vectors[0]), 0.0);
        foreach ($vectors as $index => $vector) {
            foreach ($vector as $dimension => $value) {
                $mean[$dimension] += $value * mb_strlen($chunks[$index]);
            }
        }

        return $this->normalizeVector($mean);
    }
```

## App\Services\AIMatchingService::matchSkills

```php
    public function matchSkills(array $resumeSkillIds, array $requiredSkillIds): array
    {
        $known = JobCatalog::all('skills')->keyBy('id');
        $resumeIds = array_values(array_unique($resumeSkillIds));
        $requiredIds = array_values(array_unique($requiredSkillIds));
        sort($resumeIds);
        sort($requiredIds);
        $result = ['skill_score' => null, 'matched_skills' => [], 'missing_skills' => [],
            'missing_data' => [], 'reasons' => []];
        foreach (array_merge($resumeIds, $requiredIds) as $id) {
            if (! is_int($id) || ! $known->has($id)) {
                $result['missing_data'][] = 'invalid_skill_catalog_code';
                $result['reasons'][] = 'Có mã kỹ năng không còn hợp lệ; không bỏ qua để làm sai mẫu số.';

                return $result;
            }
        }
        foreach ($requiredIds as $id) {
            $key = in_array($id, $resumeIds, true) ? 'matched_skills' : 'missing_skills';
            $result[$key][] = ['skill_id' => $id, 'name' => $known[$id]->name];
        }
        // Giữ độ chính xác đến bước tính tổng; chỉ tổng cuối cùng mới làm tròn 2 chữ số.
        $result['skill_score'] = $requiredIds ? 100 * count($result['matched_skills']) / count($requiredIds) : 0.0;
        $result['reasons'][] = $requiredIds
            ? 'Tìm thấy '.count($result['matched_skills']).'/'.count($requiredIds).' kỹ năng bắt buộc trong kết quả CV.'
            : 'Tin không có kỹ năng bắt buộc: điểm kỹ năng bằng 0 theo công thức v1.';
        $result['reasons'][] = 'Kỹ năng chưa tìm thấy nghĩa là chưa có bằng chứng trong CV, không khẳng định ứng viên không có.';

        return $result;
    }
```

## App\Services\AIMatchingService::totalScore

```php
    public function totalScore(?float $semanticScore, ?float $skillScore): ?float
    {
        foreach ([$semanticScore, $skillScore] as $score) {
            if ($score !== null && (! is_finite($score) || $score < 0 || $score > 100)) {
                throw new InvalidArgumentException('Điểm thành phần phải nằm trong khoảng 0–100.');
            }
        }
        if ($semanticScore === null || $skillScore === null) {
            return null;
        }

        return round(
            config('ai.matching.semantic_weight') * $semanticScore
            + config('ai.matching.skill_weight') * $skillScore,
            2
        );
    }
```

