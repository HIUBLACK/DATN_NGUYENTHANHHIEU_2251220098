<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Test công thức bằng fixture nhỏ riêng, không xác nhận nhãn corpus thật. */
class AIExperimentReviewTest extends TestCase
{
    public function test_review_gate_ranking_and_extraction_metrics(): void
    {
        $root = sys_get_temp_dir().'/viejob-review-'.bin2hex(random_bytes(6));
        mkdir($root.'/dataset', 0777, true);
        mkdir($root.'/review', 0777, true);
        $write = function ($name, $rows) use ($root) {
            $file = fopen($root.'/'.$name, 'w');
            fputcsv($file, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($file, array_values($row));
            }
            fclose($file);
        };
        $run = fn ($mode) => new Process([PHP_BINARY, __DIR__.'/../Support/ai-experiment-review.php', $mode, $root]);
        try {
            file_put_contents($root.'/dataset/manifest.json', json_encode([['cv_id' => 'C1', 'job_id' => 'J1']]));
            $label = ['cv_id' => 'C1', 'job_id' => 'J1', 'relevance_0_3' => 3, 'reviewer_id' => 'fixture-only',
                'reviewed_at' => '2026-12-04', 'status' => 'unreviewed'];
            $write('review/relevance.csv', [$label]);
            $process = $run('ranking');
            $process->run();
            $this->assertSame(2, $process->getExitCode());
            $this->assertFileDoesNotExist($root.'/review/confirmed-ranking-metrics.csv');
            $label['status'] = 'confirmed';
            $write('review/relevance.csv', [$label]);
            $ranks = [];
            foreach (['keyword', 'skill', 'semantic', 'matching_50_50', 'matching_60_40', 'matching_40_60'] as $method) {
                $ranks[] = ['method' => $method, 'cv_id' => 'C1', 'rank' => 1, 'job_id' => 'J1'];
            }
            $write('ranking-comparison.csv', $ranks);
            $process = $run('ranking');
            $process->mustRun();
            $output = fopen($root.'/review/confirmed-ranking-metrics.csv', 'r');
            fgetcsv($output);
            $first = fgetcsv($output);
            fclose($output);
            $this->assertEquals(0.2, (float) $first[2]);
            $this->assertEquals(1, (float) $first[3]);
            $this->assertEquals(1, (float) $first[4]);
            $confirmed = ['reviewer_id' => 'fixture-only', 'reviewed_at' => '2026-12-04', 'status' => 'confirmed'];
            $write('review/extraction-facts.csv', [['document_id' => 'CV1', 'section' => 'technical_skills',
                'confirmed_facts_json' => '["PHP"]'] + $confirmed]);
            $write('extraction-results.csv', [['document_id' => 'CV1', 'section' => 'technical_skills',
                'claims_json' => '[{"text":"PHP"},{"text":"Docker"}]']]);
            $adjudication = ['document_id' => 'CV1', 'section' => 'technical_skills', 'matched_pairs_json' => '[[0,0]]'] + $confirmed;
            $write('review/extraction-adjudication.csv', [$adjudication]);
            $run('extraction')->mustRun();
            $output = fopen($root.'/review/confirmed-extraction-metrics.csv', 'r');
            fgetcsv($output);
            $first = fgetcsv($output);
            fclose($output);
            $this->assertEquals(0.5, (float) $first[4]);
            $this->assertEquals(1, (float) $first[5]);
            $this->assertEqualsWithDelta(2 / 3, (float) $first[6], 0.00001);
            $adjudication['matched_pairs_json'] = '[[0,0],[0,1]]';
            $write('review/extraction-adjudication.csv', [$adjudication]);
            $process = $run('extraction');
            $process->run();
            $this->assertSame(2, $process->getExitCode());
        } finally {
            // Chỉ dọn file fixture trong thư mục ngẫu nhiên đã tạo bởi test này.
            foreach (['dataset', 'review', ''] as $folder) {
                foreach (glob($root.'/'.$folder.'/*') as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
                if ($folder !== '') {
                    rmdir($root.'/'.$folder);
                }
            }
            rmdir($root);
        }
    }
}
