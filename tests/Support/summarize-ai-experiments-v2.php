<?php

/** Tổng hợp số liệu đã lưu; không chạy model, không đọc hoặc ghi database. */
$root = dirname(__DIR__, 2).'/docs/ai-experiments-v2';
if (isset($argv[1])) {
    if (! preg_match('/^full-rerun-\d{8}-\d{6}$/', $argv[1])) {
        throw new RuntimeException('Invalid experiment folder');
    }
    $root .= '/'.$argv[1];
}
// Giữ nguyên ảnh chụp ban đầu; xuất trạng thái terminal đã đọc từ DB test trước khi dọn.
if (is_file($root.'/outputs/job-terminal-snapshot.json')) {
    if (! is_file($root.'/outputs/job-initial-observations.json')) {
        copy($root.'/job-extraction-results.json', $root.'/outputs/job-initial-observations.json');
    }
    copy($root.'/outputs/job-terminal-snapshot.json', $root.'/job-extraction-results.json');
}
function readRows(string $path): array
{
    if (! is_file($path)) {
        return [];
    }
    $file = fopen($path, 'r');
    $header = fgetcsv($file);
    $rows = [];
    while (($values = fgetcsv($file)) !== false) {
        $rows[] = array_combine($header, $values);
    }
    fclose($file);

    return $rows;
}
function writeRows(string $path, array $rows): void
{
    if (! $rows) {
        return;
    }
    $file = fopen($path, 'w');
    fputcsv($file, array_keys($rows[0]));
    foreach ($rows as $row) {
        fputcsv($file, array_values($row));
    }
    fclose($file);
}
$pairs = readRows($root.'/matching-results.csv');
$checks = readRows($root.'/e2e-test-results.csv');
$times = readRows($root.'/performance-results.csv');
$audit = [];
$jobResults = json_decode(file_get_contents($root.'/job-extraction-results.json'), true);
foreach ($jobResults as $id => $job) {
    $claims = array_column($job['analysis']['required_skills'] ?? [], 'skill_id');
    $pivot = array_column($job['pivot'], 'skill_id');
    sort($claims);
    sort($pivot);
    $audit[] = ['check' => 'job_terminal', 'sample' => $id, 'status' => $job['status'] === 'completed' ? 'PASS' : 'FAIL',
        'detail' => $job['error'] ?? 'completed'];
    $audit[] = ['check' => 'skill_pivot_consistency', 'sample' => $id, 'status' => $claims === $pivot ? 'PASS' : 'FAIL',
        'detail' => 'Exact normalized skill IDs versus stored pivot'];
}
foreach ($pairs as $pair) {
    $score = $pair['score'];
    $valid = $pair['status'] !== 'completed' ? $score === '' : ($pair['semantic'] !== '' &&
        abs((float) $score - round($pair['formula'] === 'v2-semantic-only' ? (float) $pair['semantic']
            : .6 * (float) $pair['semantic'] + .4 * (float) $pair['skill'], 2)) < .001);
    $audit[] = ['check' => 'formula_and_null', 'sample' => $pair['cv_id'].'-'.$pair['job_id'],
        'status' => $valid ? 'PASS' : 'FAIL', 'detail' => $pair['formula']];
}
foreach (glob($root.'/outputs/*-evaluation.json') as $path) {
    $cvId = substr(basename($path), 0, 4);
    $evaluations = json_decode(file_get_contents($path), true);
    foreach ($evaluations as $evaluation) {
        $target = null;
        foreach ($pairs as $pair) {
            if ($pair['cv_id'] === $cvId && (int) $pair['job_version_id'] === $evaluation['job_version_id']) {
                $target = $pair;
                break;
            }
        }
        $equal = $target && $evaluation['evaluation_status'] === 'completed'
            && abs((float) $target['score'] - (float) $evaluation['score']) < .011
            && abs((float) $target['semantic'] - (float) $evaluation['semantic_score']) < .011;
        $audit[] = ['check' => 'evaluation_matching_consistency', 'sample' => $cvId,
            'status' => $equal ? 'PASS' : 'FAIL', 'detail' => 'Compare same CV and JobVersion, persisted decimal tolerance 0.01'];
    }
}
writeRows($root.'/consistency-checks.csv', $audit);
$rankings = [];
$review = [];
for ($cv = 1; $cv <= 12; $cv++) {
    $cvId = sprintf('CV%02d', $cv);
    for ($job = 1; $job <= 13; $job++) {
        $review[] = ['cv_id' => $cvId, 'job_id' => sprintf('JOB%02d', $job), 'relevance_0_to_3' => '',
            'explanation' => '', 'reviewer' => '', 'confirmed_at' => '', 'status' => 'unreviewed'];
    }
    // Cùng tập ứng viên xếp hạng giữa sáu baseline; NULL không bị thay bằng 0.
    $common = array_values(array_filter($pairs, fn ($r) => $r['cv_id'] === $cvId
        && $r['status'] === 'completed' && $r['semantic'] !== '' && $r['skill'] !== ''));
    $methods = ['keyword', 'skill', 'semantic', 'matching_50_50', 'matching_60_40', 'matching_40_60'];
    foreach ($methods as $method) {
        $ordered = $common;
        usort($ordered, fn ($a, $b) => (float) $b[$method] <=> (float) $a[$method] ?: strcmp($a['job_id'], $b['job_id']));
        foreach ($ordered as $index => $row) {
            $rankings[] = ['cv_id' => $cvId, 'method' => $method, 'rank' => $index + 1, 'job_id' => $row['job_id'],
                'score' => $row[$method], 'eligible_jobs' => count($ordered), 'pool' => 'common_valid_components',
                'precision_at_5' => '', 'recall_at_5' => '', 'ndcg_at_5' => '', 'ground_truth' => 'unreviewed'];
        }
    }
    $current = array_values(array_filter($pairs, fn ($r) => $r['cv_id'] === $cvId && $r['status'] === 'completed' && $r['score'] !== ''));
    usort($current, fn ($a, $b) => (float) $b['score'] <=> (float) $a['score'] ?: strcmp($a['job_id'], $b['job_id']));
    foreach ($current as $index => $row) {
        $rankings[] = ['cv_id' => $cvId, 'method' => 'current_with_semantic_only', 'rank' => $index + 1, 'job_id' => $row['job_id'],
            'score' => $row['score'], 'eligible_jobs' => count($current), 'pool' => 'all_completed',
            'precision_at_5' => '', 'recall_at_5' => '', 'ndcg_at_5' => '', 'ground_truth' => 'unreviewed'];
    }
}
writeRows($root.'/ranking-comparison.csv', $rankings);
if (! is_file($root.'/review/relevance-labels.csv')) {
    writeRows($root.'/review/relevance-labels.csv', $review);
}
$facts = [];
foreach (['CV' => 12, 'JOB' => 13] as $kind => $count) {
    $sections = $kind === 'CV'
        ? ['technical_skills', 'professional_roles', 'work_experience', 'education', 'certifications', 'projects', 'professional_summary']
        : ['required_skills', 'professional_roles', 'experience_requirements', 'education_certifications', 'responsibilities', 'other_requirements'];
    for ($number = 1; $number <= $count; $number++) {
        foreach ($sections as $section) {
            $facts[] = ['document_id' => sprintf('%s%02d', $kind, $number), 'section' => $section,
                'expected_facts_json' => '', 'source_evidence' => '', 'reviewer' => '', 'confirmed_at' => '', 'status' => 'unreviewed'];
        }
    }
}
if (! is_file($root.'/review/extraction-labels.csv')) {
    writeRows($root.'/review/extraction-labels.csv', $facts);
}
// Tách thời gian suy luận/load do Ollama trả về khỏi wall-clock của toàn pipeline.
$inference = [];
foreach (glob($root.'/outputs/*-raw-*.json') as $path) {
    $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $inference[] = ['file' => basename($path), 'model' => $data['model'] ?? '',
        'total_seconds' => isset($data['total_duration']) ? $data['total_duration'] / 1e9 : null,
        'load_seconds' => isset($data['load_duration']) ? $data['load_duration'] / 1e9 : null,
        'prompt_eval_seconds' => isset($data['prompt_eval_duration']) ? $data['prompt_eval_duration'] / 1e9 : null,
        'generation_seconds' => isset($data['eval_duration']) ? $data['eval_duration'] / 1e9 : null,
        'output_tokens' => $data['eval_count'] ?? null, 'done_reason' => $data['done_reason'] ?? ''];
}
writeRows($root.'/inference-results.csv', $inference);
$groups = [];
foreach ($times as $row) {
    $groups[$row['stage']][] = $row;
}
$statistics = [];
foreach ($groups as $stage => $rows) {
    $values = array_map(fn ($r) => (float) $r['seconds'], $rows);
    sort($values);
    $n = count($values);
    $statistics[] = ['stage' => $stage, 'n' => $n, 'returned' => count(array_filter($rows, fn ($r) => $r['status'] === 'returned')),
        'failed' => count(array_filter($rows, fn ($r) => $r['status'] === 'failed')), 'mean' => array_sum($values) / $n,
        'min' => $values[0], 'max' => $values[$n - 1], 'p95' => $n >= 20 ? $values[(int) ceil(.95 * $n) - 1] : null];
}
writeRows($root.'/performance-summary.csv', $statistics);
$completed = count(array_filter($pairs, fn ($r) => $r['status'] === 'completed'));
$semanticOnly = count(array_filter($pairs, fn ($r) => $r['status'] === 'completed' && $r['formula'] === 'v2-semantic-only'));
$pass = count(array_filter($checks, fn ($r) => $r['status'] === 'PASS'));
$fail = count($checks) - $pass;
$summary = ['pairs_recorded' => count($pairs), 'completed' => $completed, 'unscored' => count($pairs) - $completed,
    'semantic_only' => $semanticOnly, 'integration_checks_pass' => $pass, 'integration_checks_fail' => $fail,
    'ground_truth' => 'unreviewed', 'official_quality_metrics' => null];
file_put_contents($root.'/summary.json',json_encode($summary,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($summary,JSON_UNESCAPED_UNICODE),PHP_EOL;
