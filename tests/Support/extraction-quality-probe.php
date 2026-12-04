<?php

// Chỉ dữ liệu giả lập; không đọc/ghi hồ sơ thật, không dispatch Queue hoặc Screening.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Services\AIOllamaService;
use App\Services\AISemanticSimilarityService;
use App\Services\BaselineSemanticService;
use Illuminate\Contracts\Console\Kernel;

$stage = $argv[1] ?? 'baseline';
if (! in_array($stage, ['baseline', 'embedding', 'combined', 'extraction'], true)) {
    throw new RuntimeException('Stage must be baseline, embedding or combined.');
}
$path = storage_path('app/private/extraction-quality-baseline.json');
$ollama = app(AIOllamaService::class);
$semantic = app(AISemanticSimilarityService::class);
if ($stage === 'extraction') {
    // Bản Service gốc chỉ dùng cho đối chứng, xuất từ commit baseline vào private storage.
    require storage_path('app/private/BaselineSemanticService.php');
    $semantic = new BaselineSemanticService($ollama);
}
$samples = [
    'business_vi' => 'Data Analyst. Kỹ năng: SQL, Python, Excel. Phân tích doanh thu, hành vi khách hàng và hiệu quả kinh doanh. Xây dựng báo cáo bán hàng và dashboard hỗ trợ quyết định kinh doanh.',
    'environment_vi' => 'Data Analyst. Kỹ năng: SQL, Python, Excel. Phân tích nhiệt độ, lượng mưa và chất lượng môi trường. Xây dựng báo cáo khí tượng và dashboard hỗ trợ dự báo thời tiết.',
    'backend_en' => 'Backend Developer. Skills: SQL, Python, Excel. Implement backend APIs and database transactions. Build automated tests for order processing and improve API performance.',
    'student_en' => 'Student project. Skills: SQL, Python, Excel. Built a sales dashboard to analyze revenue and customer purchasing trends. No professional work experience.',
];
$jobText = 'Data Analyst. Yêu cầu SQL, Python, Excel. Phân tích doanh thu và hành vi khách hàng. Xây dựng dashboard bán hàng. Đánh giá hiệu quả kinh doanh. Làm sạch dữ liệu. Phối hợp với bộ phận kinh doanh. Yêu cầu tốt nghiệp đại học. Ưu tiên IELTS 6.5. Quyền lợi: thưởng tháng 13, bảo hiểm đầy đủ.';
$started = microtime(true);
if (in_array($stage, ['embedding', 'extraction'], true)) {
    $input = $stage === 'embedding' ? $path : storage_path('app/private/extraction-quality-combined.json');
    $analyses = json_decode(file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
} else {
    $analyses = ['job' => $ollama->analyzeJob($jobText), 'resumes' => []];
    $analyses['job']['structured_requirements'] = ['position' => 'Data Analyst', 'specialization' => 'Data Analyst', 'level' => 'Junior'];
    foreach ($samples as $name => $source) {
        $analyses['resumes'][$name] = $ollama->analyze($source);
    }
    $output = $stage === 'baseline' ? $path : storage_path('app/private/extraction-quality-combined.json');
    file_put_contents($output, json_encode($analyses, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}
$scores = [];
foreach ($analyses['resumes'] as $name => $analysis) {
    $result = $semantic->compare(
        $semantic->prepareText($analysis, 'resume', ['SQL', 'Python', 'Excel']),
        $semantic->prepareText($analyses['job'], 'job', ['SQL', 'Python', 'Excel']),
        ['synthetic-quality', $stage, $name]
    );
    // Tập kỹ năng giả lập giữ nguyên cả ba giai đoạn để chỉ đo ảnh hưởng ngữ nghĩa.
    $scores[$name] = ['semantic' => round($result['semantic_score'], 2), 'skill' => 100,
        'total' => round(0.6 * $result['semantic_score'] + 40, 2)];
}
$report = ['stage' => $stage, 'seconds' => round(microtime(true) - $started, 2), 'scores' => $scores];
file_put_contents(storage_path('app/private/extraction-quality-'.$stage.'-scores.json'), json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
