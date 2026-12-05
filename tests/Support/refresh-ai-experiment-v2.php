<?php

use App\Models\JobVersion;
use App\Models\ResumeRevision;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/** Đọc snapshot cuối của database test còn sống; không chạy AI hoặc cập nhật bản ghi. */
require dirname(__DIR__, 2).'/vendor/autoload.php';
$root = dirname(__DIR__, 2).'/docs/ai-experiments-v2';
$runtime = json_decode(file_get_contents($root.'/environment-runtime.json'), true, flags: JSON_THROW_ON_ERROR);
$database = $runtime['database'];
if (! preg_match('/^viejob_models_test_[a-f0-9]{12}$/', $database)) {
    throw new RuntimeException('Unsafe experiment database name');
}
putenv('DB_DATABASE='.$database);
$_ENV['DB_DATABASE'] = $database;
$_SERVER['DB_DATABASE'] = $database;
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached()) {
    throw new RuntimeException('Cached configuration is unsafe');
}
$config = config('database.connections.'.config('database.default'));
$config['database'] = $database;
$config['url'] = null;
config(['database.connections.experiment_snapshot' => $config]);
DB::setDefaultConnection('experiment_snapshot');
$connection = DB::connection();
if ($connection->selectOne('SELECT DATABASE() AS name')->name !== $database) {
    throw new RuntimeException('Wrong database');
}
$jobs = json_decode(file_get_contents($root.'/job-extraction-results.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($jobs as &$row) {
    $version = JobVersion::findOrFail($row['version_id']);
    $row['status'] = $version->ai_analysis_status;
    $row['error'] = $version->ai_error_code;
    $row['attempts'] = $version->ai_attempt_count;
    $row['analysis'] = $version->ai_analysis_result;
    $row['pivot'] = $version->skillRequirements->toArray();
}
unset($row);
file_put_contents($root.'/outputs/job-terminal-snapshot.json', json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$cvPath = $root.'/cv-extraction-results.json';
if (is_file($cvPath)) {
    $cvs = json_decode(file_get_contents($cvPath), true, flags: JSON_THROW_ON_ERROR);
    foreach ($cvs as &$row) {
        $revision = ResumeRevision::findOrFail($row['revision_id']);
        $row['status'] = $revision->parsing_status->value;
        $row['error'] = $revision->error_code;
        $row['analysis'] = $revision->analysis_result;
    }
    unset($row);
    file_put_contents($root.'/outputs/cv-terminal-snapshot.json', json_encode($cvs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
echo json_encode(['utc' => gmdate(DATE_ATOM), 'database' => $database,
    'queue_remaining' => $connection->table('queue_jobs')->count(),
    'failed_jobs' => $connection->table('failed_jobs')->count()], JSON_PRETTY_PRINT),PHP_EOL;
