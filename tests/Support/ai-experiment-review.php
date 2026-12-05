<?php

/** Công cụ offline: xuất bảng gán nhãn mù và tính chỉ số khi người đánh giá đã xác nhận. */
$root = $argv[2] ?? __DIR__.'/../../docs/ai-experiments';
$mode = $argv[1] ?? 'export';
$review = $root.'/review';
if (! is_dir($review)) {
    mkdir($review, 0777, true);
}
function rows(string $path): array
{
    $file = fopen($path, 'r');
    $header = fgetcsv($file);
    $header[0] = ltrim($header[0], "\xEF\xBB\xBF");
    $result = [];
    while (($values = fgetcsv($file)) !== false) {
        if (count($header) !== count($values)) {
            throw new RuntimeException('CSV row width mismatch: '.$path);
        }
        $result[] = array_combine($header, $values);
    }
    fclose($file);

    return $result;
}
function csvFile(string $path, array $data, bool $preserve = false): void
{
    if ($preserve && is_file($path)) {
        return;
    }
    $file = fopen($path, 'w');
    fwrite($file, "\xEF\xBB\xBF"); // Excel đọc tiếng Việt đúng UTF-8.
    fputcsv($file, array_keys($data[0]));
    foreach ($data as $row) {
        fputcsv($file, array_values($row));
    }
    fclose($file);
}
function confirmed(array $row): void
{
    if ($row['status'] !== 'confirmed' || trim($row['reviewer_id']) === ''
        || trim($row['reviewed_at']) === '' || strtotime($row['reviewed_at']) === false) {
        throw new RuntimeException('Chưa có đủ nhãn confirmed, người đánh giá và thời gian. Không tính chỉ số chính thức.');
    }
}
$manifest = json_decode(file_get_contents($root.'/dataset/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
if ($mode === 'export') {
    $documents = [];
    $pairs = [];
    foreach ($manifest as $cv) {
        foreach (['cv', 'job'] as $kind) {
            $documents[] = ['document_id' => $cv[$kind.'_id'], 'kind' => $kind, 'source_text' => $cv[$kind.'_text'],
                'pdf_path' => $kind === 'cv' ? '../dataset/cv/'.$cv['cv_id'].'.pdf' : '',
                'comments' => '', 'reviewer_id' => '', 'reviewed_at' => '', 'status' => 'unreviewed'];
        }
        foreach ($manifest as $job) {
            $pairs[] = ['cv_id' => $cv['cv_id'], 'job_id' => $job['job_id'], 'cv_text' => $cv['cv_text'],
                'job_text' => $job['job_text'], 'relevance_0_3' => '', 'comments' => '', 'reviewer_id' => '',
                'reviewed_at' => '', 'status' => 'unreviewed'];
        }
    }
    csvFile($review.'/documents.csv', $documents, true);
    csvFile($review.'/relevance.csv', $pairs, true);
    $facts = [];
    $alignment = [];
    foreach (rows($root.'/extraction-results.csv') as $row) {
        $facts[] = ['document_id' => $row['document_id'], 'section' => $row['section'], 'confirmed_facts_json' => '',
            'comments' => '', 'reviewer_id' => '', 'reviewed_at' => '', 'status' => 'unreviewed'];
        $alignment[] = ['document_id' => $row['document_id'], 'section' => $row['section'],
            'claims_json' => $row['claims_json'], 'matched_pairs_json' => '', 'comments' => '',
            'reviewer_id' => '', 'reviewed_at' => '', 'status' => 'unreviewed'];
    }
    csvFile($review.'/extraction-facts.csv', $facts, true);
    csvFile($review.'/extraction-adjudication.csv', $alignment, true);
    echo "Exported blind CSVs; existing reviews preserved.\n";
    exit;
}
if (! in_array($mode, ['ranking', 'extraction'], true)) {
    throw new RuntimeException('Use export, ranking or extraction.');
}
try {
    if ($mode === 'ranking') {
        $labels = [];
        $expected = [];
        foreach ($manifest as $cv) {
            foreach ($manifest as $job) {
                $expected[$cv['cv_id'].'/'.$job['job_id']] = true;
            }
        }
        foreach (rows($review.'/relevance.csv') as $row) {
            confirmed($row);
            $key = $row['cv_id'].'/'.$row['job_id'];
            if (! isset($expected[$key]) || isset($labels[$row['cv_id']][$row['job_id']])
                || ! preg_match('/^[0-3]$/', $row['relevance_0_3'])) {
                throw new RuntimeException('Invalid, duplicate or unexpected relevance label.');
            }
            $labels[$row['cv_id']][$row['job_id']] = (int) $row['relevance_0_3'];
            unset($expected[$key]);
        }
        if ($expected) {
            throw new RuntimeException('Missing labels for some of the 400 pairs.');
        }
        $rankings = [];
        foreach (rows($root.'/ranking-comparison.csv') as $row) {
            $rankings[$row['method']][$row['cv_id']][(int) $row['rank']] = $row['job_id'];
        }
        $output = [];
        $macro = [];
        foreach (['keyword', 'skill', 'semantic', 'matching_50_50', 'matching_60_40', 'matching_40_60'] as $method) {
            foreach ($labels as $cvId => $truth) {
                $ranked = $rankings[$method][$cvId] ?? [];
                ksort($ranked);
                $top = array_slice($ranked, 0, 5);
                $relevant = count(array_filter($truth, fn ($label) => $label >= 2));
                $hits = 0;
                $dcg = 0;
                foreach ($top as $index => $jobId) {
                    $label = $truth[$jobId];
                    $hits += (int) ($label >= 2);
                    $dcg += (2 ** $label - 1) / log($index + 2, 2);
                }
                $ideal = array_values($truth);
                rsort($ideal);
                $idcg = 0;
                foreach (array_slice($ideal, 0, 5) as $index => $label) {
                    $idcg += (2 ** $label - 1) / log($index + 2, 2);
                }
                $output[] = ['method' => $method, 'cv_id' => $cvId, 'precision_at_5' => $hits / 5,
                    'recall_at_5' => $relevant ? $hits / $relevant : '', 'ndcg_at_5' => $idcg ? $dcg / $idcg : '',
                    'available_jobs' => count($ranked), 'relevant_total_20' => $relevant];
            }
            $subset = array_filter($output, fn ($row) => $row['method'] === $method);
            $summary = ['method' => $method];
            foreach (['precision_at_5', 'recall_at_5', 'ndcg_at_5'] as $metric) {
                $values = array_values(array_filter(array_column($subset, $metric), fn ($value) => $value !== ''));
                $summary[$metric] = $values ? array_sum($values) / count($values) : '';
                $summary[$metric.'_n'] = count($values);
            }
            $macro[] = $summary;
        }
        csvFile($review.'/confirmed-ranking-metrics.csv', $output);
        csvFile($review.'/confirmed-ranking-summary.csv', $macro);
    } else {
        $facts = [];
        foreach (rows($review.'/extraction-facts.csv') as $row) {
            confirmed($row);
            $key = $row['document_id'].'/'.$row['section'];
            if (isset($facts[$key])) {
                throw new RuntimeException('Duplicate fact section.');
            }
            $values = json_decode($row['confirmed_facts_json'], true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($values) || ! array_is_list($values)) {
                throw new RuntimeException('Facts must be a JSON list.');
            }
            $facts[$key] = $values;
        }
        $original = [];
        foreach (rows($root.'/extraction-results.csv') as $row) {
            $original[$row['document_id'].'/'.$row['section']] = json_decode($row['claims_json'], true, flags: JSON_THROW_ON_ERROR);
        }
        if (array_diff_key($original, $facts) || array_diff_key($facts, $original)) {
            throw new RuntimeException('Fact sections must match all 280 original rows.');
        }
        $seen = [];
        $groups = [];
        foreach (rows($review.'/extraction-adjudication.csv') as $row) {
            confirmed($row);
            $key = $row['document_id'].'/'.$row['section'];
            if (! isset($original[$key]) || isset($seen[$key])) {
                throw new RuntimeException('Invalid/duplicate adjudication section.');
            }
            $seen[$key] = true;
            $matches = json_decode($row['matched_pairs_json'], true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($matches) || ! array_is_list($matches)) {
                throw new RuntimeException('Pairs must be a JSON list.');
            }
            $usedFacts = [];
            $usedClaims = [];
            foreach ($matches as $pair) {
                if (! is_array($pair) || count($pair) !== 2 || ! array_is_list($pair)
                    || ! is_int($pair[0]) || ! is_int($pair[1])
                    || ! isset($facts[$key][$pair[0]], $original[$key][$pair[1]])
                    || isset($usedFacts[$pair[0]]) || isset($usedClaims[$pair[1]])) {
                    throw new RuntimeException('Fact/claim alignment must be valid and one-to-one.');
                }
                $usedFacts[$pair[0]] = true;
                $usedClaims[$pair[1]] = true;
            }
            $group = substr($row['document_id'], 0, 2).'/'.$row['section'];
            $groups[$group] ??= ['tp' => 0, 'fp' => 0, 'fn' => 0];
            $groups[$group]['tp'] += count($matches);
            $groups[$group]['fp'] += count($original[$key]) - count($matches);
            $groups[$group]['fn'] += count($facts[$key]) - count($matches);
        }
        if (array_diff_key($original, $seen)) {
            throw new RuntimeException('Incomplete adjudication.');
        }
        $output = [];
        foreach ($groups as $group => $counts) {
            ['tp' => $tp, 'fp' => $fp, 'fn' => $fn] = $counts;
            $output[] = ['group' => $group] + $counts + ['precision' => $tp + $fp ? $tp / ($tp + $fp) : '',
                'recall' => $tp + $fn ? $tp / ($tp + $fn) : '', 'f1' => 2 * $tp + $fp + $fn ? 2 * $tp / (2 * $tp + $fp + $fn) : ''];
        }
        csvFile($review.'/confirmed-extraction-metrics.csv', $output);
    }
    echo "Computed confirmed metrics without invoking AI.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(2);
}
