<?php

namespace Tests\Feature;

use App\Models\JobVersion;
use App\Services\AIJobSkillService;
use App\Services\AIMatchingService;
use App\Services\AIOllamaService;
use App\Support\JobCatalog;
use Illuminate\Support\Facades\Http;
use Tests\AuthenticatedDemoTestCase;

class AIRequiredSkillsTest extends AuthenticatedDemoTestCase
{
    public function test_translated_skill_uses_only_verified_catalog_evidence(): void
    {
        $ollama = app(AIOllamaService::class);
        $validate = new \ReflectionMethod($ollama, 'validate');
        $raw = array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []);
        $raw['required_skills'] = [$this->claim('Use Python', 'Sử dụng Python và SQL.')];
        $result = $validate->invoke($ollama, $raw, 'Sử dụng Python và SQL.', AIOllamaService::JOB_SECTIONS);
        $this->assertSame('Sử dụng Python và SQL.', $result['required_skills'][0]['text']);
        $resolved = app(AIJobSkillService::class)->resolve($result, 'Sử dụng Python và SQL.');
        $this->assertSame('required', $resolved['skill_resolution']['state']);
        $this->assertCount(2, $resolved['required_skills']);
        $this->expectExceptionMessage('unsupported_ai_claim');
        $validate->invoke($ollama, $raw, 'Không có trích dẫn đó.', AIOllamaService::JOB_SECTIONS);
    }

    public function test_explicit_absence_is_not_overridden_by_misclassified_duties(): void
    {
        $source = 'Có khả năng giao tiếp và học hỏi. Không yêu cầu kỹ năng công nghệ cụ thể.';
        $result = $this->resolve($source, [$this->claim('Theo dõi tiến độ', 'Theo dõi tiến độ')]);
        $this->assertSame('none', $result['skill_resolution']['state']);
        $this->assertSame('no_required_skills', $result['skill_resolution']['semantic_only_reason']);
        $conflict = $this->resolve($source.' Bắt buộc sử dụng UnknownToolXYZ.', []);
        $this->assertSame('insufficient', $conflict['skill_resolution']['state']);
        $known = $this->resolve($source.' Thành thạo PHP.', []);
        $this->assertSame('required', $known['skill_resolution']['state']);
    }

    public function test_new_job_schema_has_only_one_skills_list(): void
    {
        Http::preventStrayRequests();
        $response = array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []);
        unset($response['preferred_skills']);
        $response['required_skills'] = [$this->claim('Docker', 'Docker là lợi thế')];
        Http::fake(['*' => Http::response([
            'done' => true, 'message' => ['content' => json_encode($response)],
        ])]);
        $analysis = app(AIOllamaService::class)->analyzeJob('requirements: Docker là lợi thế');
        $this->assertSame([], $analysis['preferred_skills']);
        $this->assertCount(1, $analysis['required_skills']);
        Http::assertSent(fn ($request) => ! isset($request['format']['properties']['preferred_skills'])
            && ! in_array('preferred_skills', $request['format']['required'], true)
        );
    }

    private function resolve(string $source, array $required, array $preferred = []): array
    {
        $analysis = array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []);
        $analysis['required_skills'] = $required;
        $analysis['preferred_skills'] = $preferred;

        return app(AIJobSkillService::class)->resolve($analysis, $source);
    }

    private function claim(string $text, ?string $evidence = null): array
    {
        return ['text' => $text, 'evidence' => $evidence ?? $text];
    }

    public function test_catalog_fallback_keeps_source_evidence_aliases_boundaries_and_unique_ids(): void
    {
        $source = "Thành thạo PHP.\nBiết sử dụng Git để quản lý mã nguồn.\nReactJS và JavaScript.\nGitHub.\nGit.";
        $result = $this->resolve($source, [$this->claim('PHP', 'Thành thạo PHP.')]);
        $this->assertSame('required', $result['skill_resolution']['state']);
        $this->assertSame([], $result['skill_resolution']['omitted_skill_ids']);
        $this->assertContains(2, $result['skill_resolution']['supplemented_skill_ids']);
        $skills = collect($result['required_skills'])->keyBy('skill_id');
        $this->assertSame('Biết sử dụng Git để quản lý mã nguồn.', $skills[2]['evidence']);
        $this->assertSame('catalog_evidence', $skills[2]['source']);
        $this->assertFalse($skills->has(121)); // JavaScript không phải Java.
        $this->assertCount(5, $skills);
        foreach ($skills as $claim) {
            $this->assertStringContainsString($claim['evidence'], $source);
        }
        $githubOnly = $this->resolve('GitHub', []);
        $this->assertSame(['GitHub'], array_column($githubOnly['required_skills'], 'name'));
    }

    public function test_rejected_claims_are_ignored_and_source_skills_are_completed(): void
    {
        $source = "PHP Laravel MySQL REST API Git Docker.\nCó khả năng làm việc nhóm.";
        $analysis = array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []);
        $analysis['required_skills'] = [
            $this->claim('PHP Laravel MySQL REST API Git Docker.'),
            $this->claim('Có khả năng làm việc nhóm.'),
            $this->claim('Python', 'Không có trong nguồn'),
        ];
        $analysis['rejected_claim_counts'] = ['required_skills' => 2];
        $service = app(AIJobSkillService::class);
        $result = $service->resolve($analysis, $source);
        $this->assertSame('required', $result['skill_resolution']['state']);
        $this->assertCount(6, $result['required_skills']);
        $this->assertNotContains('Python', array_column($result['required_skills'], 'name'));
        $this->assertSame([], $result['skill_resolution']['omitted_skill_ids']);
        $missing = $service->resolve($analysis, $source."\nBiết sử dụng Java.");
        $this->assertSame('required', $missing['skill_resolution']['state']);
        $analysis['required_skills'] = [];
        $empty = $service->resolve($analysis, 'Không yêu cầu kỹ năng.');
        $this->assertSame('insufficient', $empty['skill_resolution']['state']);
    }

    public function test_aliases_boundaries_and_optional_claims(): void
    {
        $names = JobCatalog::skillsInVerifiedClaims([$this->claim('ReactJS VueJS JavaScript GitHub')], true)->pluck('name')->all();
        $this->assertContains('React', $names);
        $this->assertContains('Vue.js', $names);
        $this->assertNotContains('Java', $names);
        $this->assertNotContains('Git', $names);
        $result = $this->resolve('Thành thạo PHP. Docker là lợi thế.', [
            $this->claim('PHP', 'Thành thạo PHP'), $this->claim('Docker'),
        ]);
        $this->assertSame('required', $result['skill_resolution']['state']);
        $this->assertEqualsCanonicalizing(['PHP', 'Docker'], array_column($result['required_skills'], 'name'));
        $this->assertSame([], $result['preferred_skills']);
        $list = $this->resolve('Must know ReactJS and TypeScript.', [
            $this->claim('ReactJS', 'Must know ReactJS'),
        ]);
        $this->assertSame('required', $list['skill_resolution']['state']);
        $this->assertEqualsCanonicalizing(['React', 'TypeScript'], array_column($list['required_skills'], 'name'));
        $omittedSentence = $this->resolve("Must know ReactJS.\nMust know TypeScript.", [
            $this->claim('ReactJS', 'Must know ReactJS'),
        ]);
        $this->assertSame('required', $omittedSentence['skill_resolution']['state']);
        $this->assertContains(107, $omittedSentence['skill_resolution']['supplemented_skill_ids']);
        $header = $this->resolve("Ưu tiên:\nDocker", [$this->claim('Docker')]);
        $this->assertSame(['Docker'], array_column($header['required_skills'], 'name'));
        $this->assertSame('required', $header['skill_resolution']['state']);
    }

    public function test_empty_optional_and_missing_evidence_are_distinct(): void
    {
        $optional = $this->resolve('Docker là lợi thế', [], [$this->claim('Docker', 'Docker là lợi thế')]);
        $this->assertSame('required', $optional['skill_resolution']['state']);
        $none = $this->resolve('Không yêu cầu kỹ năng kỹ thuật. Được đào tạo tại công ty.', []);
        $this->assertSame('none', $none['skill_resolution']['state']);
        $missing = $this->resolve('Thành thạo PHP', []);
        $this->assertSame('required', $missing['skill_resolution']['state']);
        $unknown = $this->resolve('Thành thạo UnknownTool', [$this->claim('UnknownTool')]);
        $this->assertSame('none', $unknown['skill_resolution']['state']);
        $this->assertSame('outside_catalog', $unknown['skill_resolution']['semantic_only_reason']);
        $dutiesOnly = $this->resolve('Làm việc nhóm', [$this->claim('PHP', 'Phát triển PHP')]);
        $this->assertSame('insufficient', $dutiesOnly['skill_resolution']['state']);
    }

    public function test_all_mentions_are_deduplicated_without_optional_classification(): void
    {
        $result = $this->resolve('PHP', [$this->claim('PHP'), $this->claim('PHP')]);
        $this->assertCount(1, $result['required_skills']);
        $conflict = $this->resolve("Bắt buộc PHP\nPHP không bắt buộc", [$this->claim('PHP')]);
        $this->assertSame('required', $conflict['skill_resolution']['state']);
    }

    public function test_semantic_only_requires_explicit_verified_state(): void
    {
        $matching = app(AIMatchingService::class);
        $version = new JobVersion;
        $version->setRelation('skillRequirements', collect());
        $version->ai_analysis_result = [];
        $this->assertNotEmpty($matching->matchJobSkills($version, [])['missing_data']);
        $version->ai_analysis_result = $this->resolve('Không yêu cầu kỹ năng', []);
        $result = $matching->matchJobSkills($version, []);
        $this->assertSame([], $result['missing_data']);
        $this->assertNull($result['skill_score']);
        $this->assertSame('v2-semantic-only', $result['formula_version']);
        $this->assertSame(83.94, $matching->totalScore(83.94, null, true));
        $this->assertNull($matching->totalScore(83.94, null));
        $this->assertSame(90.36, $matching->totalScore(83.94, 100));
    }

    public function test_json_and_pivot_disagreement_blocks_matching(): void
    {
        $version = new JobVersion;
        $version->setRelation('skillRequirements', collect());
        $version->ai_analysis_result = $this->resolve('PHP', [$this->claim('PHP')]);
        $result = app(AIMatchingService::class)->matchJobSkills($version, [100]);
        $this->assertContains('job_required_skills_unverified', $result['missing_data']);
        $this->assertNull($result['skill_score']);
    }

    public function test_outside_catalog_uses_semantic_only_but_invalid_evidence_still_blocks(): void
    {
        $source = 'Bắt buộc có kinh nghiệm sử dụng UnknownToolXYZ.';
        $analysis = $this->resolve($source, [$this->claim('UnknownToolXYZ', $source)]);
        $version = new JobVersion;
        $version->setRelation('skillRequirements', collect());
        $version->ai_analysis_result = $analysis;
        $result = app(AIMatchingService::class)->matchJobSkills($version, []);
        $this->assertSame([], $result['missing_data']);
        $this->assertSame('v2-semantic-only', $result['formula_version']);
        $this->assertNull($result['skill_score']);

        $mixed = $this->resolve($source.' PHP', [$this->claim('UnknownToolXYZ', $source)]);
        $this->assertSame('required', $mixed['skill_resolution']['state']);
        $this->assertSame(['PHP'], array_column($mixed['required_skills'], 'name'));

        $invalid = $this->resolve($source, [$this->claim('UnknownToolXYZ', 'Trích dẫn không có trong tin')]);
        $this->assertSame('insufficient', $invalid['skill_resolution']['state']);
        $analysis['rejected_claim_counts'] = ['required_skills' => 1];
        $analysis['required_skills'] = [$this->claim('UnknownToolXYZ', $source)];
        $rejected = app(AIJobSkillService::class)->resolve($analysis, $source);
        $this->assertSame('insufficient', $rejected['skill_resolution']['state']);
    }
}
