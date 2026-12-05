<?php

use App\Services\AIJobSkillService;
use App\Services\AIOllamaService;
use Illuminate\Contracts\Console\Kernel;

/** Smoke test chỉ gọi Ollama với nội dung giả lập, không tạo hoặc sửa dữ liệu ứng dụng. */
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$samples = [
    'required_vi' => "Thành thạo PHP và Laravel.\nBiết sử dụng MySQL.\nDocker là lợi thế, không bắt buộc.",
    'required_en' => "Must know ReactJS and TypeScript.\nDocker is nice to have, not required.",
    'optional_mentions' => "Không yêu cầu kỹ năng kỹ thuật.\nDocker là lợi thế, không bắt buộc.",
    'no_skills' => 'Không yêu cầu kỹ năng kỹ thuật. Được đào tạo tại công ty.',
    'outside_catalog' => 'Bắt buộc thành thạo UnknownToolXYZ.',
];
$results = [];
foreach ($samples as $name => $source) {
    $started = microtime(true);
    try {
        $analysis = app(AIOllamaService::class)->analyzeJob('requirements: '.$source);
        $resolved = app(AIJobSkillService::class)->resolve($analysis, $source);
        $results[] = [
            'sample' => $name, 'seconds' => round(microtime(true) - $started, 3),
            'state' => $resolved['skill_resolution']['state'],
            'skills' => array_column($resolved['required_skills'], 'name'),
            'resolution' => $resolved['skill_resolution'], 'analysis' => $analysis,
        ];
        echo $name.': '.$resolved['skill_resolution']['state'].PHP_EOL;
    } catch (Throwable $exception) {
        $results[] = ['sample' => $name, 'status' => 'failed', 'exception' => get_class($exception)];
        echo $name.': failed'.PHP_EOL;
    }
}
file_put_contents(__DIR__.'/../../docs/ai-all-skills-smoke.json', json_encode([
    'measured_at' => date(DATE_ATOM), 'model' => config('ai.model'), 'results' => $results,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
