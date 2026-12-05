<?php

use App\Services\AICvOcrService;
use App\Services\AIJobSkillService;
use App\Services\AIOllamaService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

/** Đo thành phần trên fixture local, cấm mọi truy vấn database. Không gọi lại Qwen. */
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$root = base_path('docs/ai-experiments-v2');
$runtime = json_decode(file_get_contents($root.'/environment-runtime.json'), true, flags: JSON_THROW_ON_ERROR);
config(['filesystems.disks.local.root' => $runtime['storage'].'/component-private',
    'logging.default' => 'single', 'logging.channels.single.path' => $root.'/logs/components.log',
    'cache.default' => 'array']);
DB::connection()->beforeExecuting(function () {
    throw new RuntimeException('Component measurement must not query database');
});
Storage::forgetDisk('local');
$rows = [];
foreach (['CV06_scan.pdf', 'CV10_scan.pdf', 'CV11_mixed.pdf'] as $name) {
    $pdf = file_get_contents(base_path('docs/ai-test-dataset/cv/'.$name));
    $pages = array_values((new Parser)->parseContent($pdf)->getPages());
    $scanPages = [];
    foreach ($pages as $index => $page) {
        if (mb_strlen(trim($page->getText())) < 50) {
            $scanPages[] = $index + 1;
        }
    }
    $start = hrtime(true);
    $error = '';
    try {
        $text = app(AICvOcrService::class)->readPages($pdf, $scanPages, count($pages));
        file_put_contents($root.'/outputs/'.$name.'-ocr-pages.json', json_encode($text, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
    $rows[] = ['sample' => $name, 'stage' => 'ocr_standalone_repeat', 'seconds' => (hrtime(true) - $start) / 1e9,
        'pages' => implode(',', $scanPages), 'error' => $error];
}
$ollama = app(AIOllamaService::class);
$resolver = app(AIJobSkillService::class);
$diagnostics = [];
foreach (glob($root.'/outputs/*-raw-*.json') as $path) {
    $body = json_decode(file_get_contents($path), true);
    $raw = json_decode($body['message']['content'] ?? '', true);
    if (! is_array($raw) || ! isset($raw['required_skills'])) {
        continue;
    }
    // Đối chiếu bằng chứng với toàn bộ nguồn ứng viên để nhận diện lỗi paraphrase.
    $counts = [];
    foreach (glob(base_path('docs/ai-test-dataset/job/*.txt')) as $sourcePath) {
        $source = $ollama->normalize(file_get_contents($sourcePath));
        $valid = 0;
        $total = 0;
        foreach (AIOllamaService::JOB_SECTIONS as $section => $label) {
            foreach ($raw[$section] ?? [] as $claim) {
                $total++;
                $evidence = $ollama->normalize($claim['evidence'] ?? '');
                $text = $ollama->normalize($claim['text'] ?? '');
                if ($evidence !== '' && $text !== '' && str_contains($source, $evidence) && str_contains($evidence, $text)) {
                    $valid++;
                }
            }
        }
        $counts[basename($sourcePath, '.txt')] = ['source_verified' => $valid, 'claims' => $total];
    }
    $diagnostics[basename($path)] = $counts;
}
file_put_contents($root.'/outputs/raw-evidence-diagnostics.json', json_encode($diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
// Resolver chỉ đo từ claim gốc để không mất bằng chứng ngoài danh mục sau chuẩn hóa.
foreach (glob(base_path('docs/ai-test-dataset/job/*.txt')) as $path) {
    $id = basename($path, '.txt');
    $source = file_get_contents($path);
    preg_match('/Yêu cầu ứng viên:\s*(.*?)(?:\r?\n\s*\r?\n|$)/su', $source, $match);
    $rawPaths = glob($root.'/outputs/'.$id.'-raw-*.json');
    if (! $rawPaths) {
        continue;
    }
    $body = json_decode(file_get_contents($rawPaths[0]), true);
    $raw = json_decode($body['message']['content'] ?? '', true);
    if (! is_array($raw)) {
        continue;
    }
    // Validator production được gọi trước resolver; lỗi được ghi, không bỏ qua validation.
    $start = hrtime(true);
    $error = '';
    try {
        $validate = new ReflectionMethod($ollama, 'validate');
        $validated = $validate->invoke($ollama, $raw, $ollama->normalize($source), AIOllamaService::JOB_SECTIONS);
        $resolverStart = hrtime(true);
        $resolved = $resolver->resolve($validated, $match[1] ?? '');
        $rows[] = ['sample' => $id, 'stage' => 'resolver_standalone', 'seconds' => (hrtime(true) - $resolverStart) / 1e9, 'pages' => '', 'error' => ''];
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
    $rows[] = ['sample' => $id, 'stage' => 'validation_resolver_source_probe', 'seconds' => (hrtime(true) - $start) / 1e9, 'pages' => '', 'error' => $error];
}
$handle = fopen($root.'/component-performance.csv', 'w');
fputcsv($handle, array_keys($rows[0]));
foreach ($rows as $row) {
    fputcsv($handle,$row);
}
fclose($handle);
echo 'Component measurements saved.',PHP_EOL;
