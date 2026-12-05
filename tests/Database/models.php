<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->configurationIsCached()) {
    fwrite(STDERR, "Cached configuration prevents safe test database isolation.\n");
    exit(1);
}

$originalName = config('database.default');
$original = DB::connection();
$configuration = config('database.connections.'.$originalName);
$database = 'viejob_models_test_'.bin2hex(random_bytes(6));
$configuration['database'] = $database;
$configuration['url'] = null;
unset($configuration['name']);
config(['database.connections.models_test' => $configuration]);

function schemaDefinitions(Connection $connection): array
{
    $definitions = [];
    foreach ($connection->select('SHOW TABLES') as $row) {
        $table = array_values((array) $row)[0];
        $definition = array_values((array) $connection->selectOne("SHOW CREATE TABLE `$table`"))[1];
        $definition = preg_replace('/ AUTO_INCREMENT=\d+/', '', $definition);
        // ALTER có thể đổi thứ tự CHECK trong SHOW CREATE, không đổi nội dung ràng buộc.
        preg_match_all('/^\s*CONSTRAINT .*$/m', $definition, $matches);
        $constraints = array_map(fn ($line) => rtrim(trim($line), ','), $matches[0]);
        sort($constraints);
        $definitions[$table] = preg_replace('/^\s*CONSTRAINT .*\n?/m', '', $definition).implode("\n", $constraints);
    }
    ksort($definitions);

    return $definitions;
}

$before = schemaDefinitions($original);
$migrationsBefore = $original->table('migrations')->orderBy('id')->get()->toJson();
$original->statement("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    DB::setDefaultConnection('models_test');
    $testConnection = DB::connection('models_test');
    if ($testConnection->getName() !== 'models_test' || $testConnection->getDatabaseName() !== $database) {
        throw new RuntimeException('Unsafe test connection identity.');
    }
    $catalogMigration = 'database/migrations/2026_11_25_160000_replace_managed_catalogs_with_static_options.php';
    $pendingCatalog = in_array('--pending-static-catalog', $argv, true);
    $migrationOptions = ['--database' => 'models_test', '--force' => true];
    $addressMigration = 'database/migrations/2026_11_26_100000_add_administrative_address_codes.php';
    $pendingAddress = in_array('--pending-address', $argv, true);
    if ($pendingAddress) {
        $migrationOptions['--path'] = array_values(array_filter(glob('database/migrations/*.php'), fn ($path) => $path !== $addressMigration));
    }
    if ($pendingCatalog) {
        if ($original->table('migrations')->where('migration', basename($catalogMigration, '.php'))->exists()) {
            throw new RuntimeException('Catalog migration already applied; omit pending flag.');
        }
        $migrationOptions['--path'] = array_values(array_filter(glob('database/migrations/*.php'), fn ($path) => $path !== $catalogMigration));
    }
    $screeningMigration = 'database/migrations/2026_11_29_120000_add_ai_screening_settings.php';
    $pendingScreening = ! $original->table('migrations')->where('migration', basename($screeningMigration, '.php'))->exists();
    if ($pendingScreening) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$screeningMigration]));
    }
    $evaluationMigration = 'database/migrations/2026_11_29_130000_add_ai_evaluation_enabled_to_users.php';
    $pendingEvaluation = ! $original->table('migrations')->where('migration', basename($evaluationMigration, '.php'))->exists();
    if ($pendingEvaluation) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$evaluationMigration]));
    }
    $messagingMigration = 'database/migrations/2026_11_29_140000_create_messaging_tables.php';
    $pendingMessaging = ! $original->table('migrations')->where('migration', basename($messagingMigration, '.php'))->exists();
    if ($pendingMessaging) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$messagingMigration]));
    }
    $cleanupMigration = 'database/migrations/2026_11_30_100000_remove_unused_business_columns.php';
    $pendingCleanup = ! $original->table('migrations')->where('migration', basename($cleanupMigration, '.php'))->exists();
    if ($pendingCleanup) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$cleanupMigration]));
    }
    $jobDeletionMigration = 'database/migrations/2026_11_30_110000_add_recruiter_job_soft_deletion.php';
    $pendingJobDeletion = ! $original->table('migrations')->where('migration', basename($jobDeletionMigration, '.php'))->exists();
    if ($pendingJobDeletion) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$jobDeletionMigration]));
    }
    $applicationArchiveMigration = 'database/migrations/2026_11_30_120000_add_recruiter_archive_to_applications.php';
    $pendingApplicationArchive = ! $original->table('migrations')->where('migration', basename($applicationArchiveMigration, '.php'))->exists();
    if ($pendingApplicationArchive) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$applicationArchiveMigration]));
    }
    $semanticOnlyMigration = 'database/migrations/2026_12_05_100000_allow_semantic_only_matching.php';
    $pendingSemanticOnly = ! $original->table('migrations')->where('migration', basename($semanticOnlyMigration, '.php'))->exists();
    if ($pendingSemanticOnly) {
        $paths = $migrationOptions['--path'] ?? glob('database/migrations/*.php');
        $migrationOptions['--path'] = array_values(array_diff($paths, [$semanticOnlyMigration]));
    }
    if (Artisan::call('migrate', $migrationOptions) !== 0) {
        throw new RuntimeException('Cannot prepare model test schema.');
    }
    $pendingPositions = in_array('--pending-job-positions', $argv, true);
    $positionsMigration = 'database/migrations/2026_11_19_120000_add_job_positions_and_province.php';
    if ($pendingPositions) {
        if ($original->table('migrations')->where('migration', basename($positionsMigration, '.php'))->exists()) {
            throw new RuntimeException('Position migration already applied; omit pending flag.');
        }
        if (Artisan::call('migrate:rollback', ['--database' => 'models_test', '--path' => [$positionsMigration], '--step' => 1, '--force' => true]) !== 0) {
            throw new RuntimeException('Cannot rehearse position rollback.');
        }
    }
    $pendingCompany = in_array('--pending-company-profile', $argv, true);
    $companyMigration = 'database/migrations/2026_11_18_120000_simplify_company_profile.php';
    if ($pendingCompany) {
        if ($original->table('migrations')->where('migration', basename($companyMigration, '.php'))->exists()) {
            throw new RuntimeException('Company migration already applied; omit pending flag.');
        }
        if (Artisan::call('migrate:rollback', ['--database' => 'models_test', '--path' => [$companyMigration], '--step' => 1, '--force' => true]) !== 0) {
            throw new RuntimeException('Cannot rehearse company rollback.');
        }
    }
    $pendingPasswordSetup = in_array('--pending-password-setup', $argv, true);
    $pendingJobDrafts = in_array('--pending-job-drafts', $argv, true);
    $jobDraftMigration = 'database/migrations/2026_11_17_100000_allow_incomplete_job_drafts.php';
    if ($pendingJobDrafts) {
        if ($original->table('migrations')->where('migration', basename($jobDraftMigration, '.php'))->exists()) {
            throw new RuntimeException('Job draft migration already applied; omit --pending-job-drafts.');
        }
        if (Artisan::call('migrate:rollback', ['--database' => 'models_test', '--path' => [$jobDraftMigration], '--step' => 1, '--force' => true]) !== 0) {
            throw new RuntimeException('Cannot rehearse draft migration rollback.');
        }
    }
    if ($pendingPasswordSetup) {
        $passwordMigration = 'database/migrations/2026_11_17_000000_add_has_local_password_to_users_table.php';
        if ($original->table('migrations')->where('migration', basename($passwordMigration, '.php'))->exists()) {
            throw new RuntimeException('Password setup migration already applied; omit --pending-password-setup.');
        }
        if (Artisan::call('migrate:rollback', ['--database' => 'models_test', '--path' => [$passwordMigration], '--step' => 1, '--force' => true]) !== 0) {
            throw new RuntimeException('Cannot rehearse password classification rollback.');
        }
    }
    if (in_array('--pending-google', $argv, true)) {
        $googleMigration = 'database/migrations/2026_11_16_210000_add_google_subject_to_users_table.php';
        if ($original->table('migrations')->where('migration', basename($googleMigration, '.php'))->exists()) {
            throw new RuntimeException('Google migration already applied; omit --pending-google.');
        }
        Artisan::call('migrate:rollback', ['--database' => 'models_test', '--path' => [$googleMigration], '--step' => 1, '--force' => true]);
    }
    if (schemaDefinitions($testConnection) !== $before) {
        throw new RuntimeException('Live schema differs from migrations; report drift before testing models.');
    }
    if ($pendingSemanticOnly && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$semanticOnlyMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply semantic-only migration on isolated database.');
    }
    if ($pendingScreening && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$screeningMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply screening migration on isolated database.');
    }
    if ($pendingEvaluation && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$evaluationMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply evaluation settings migration on isolated database.');
    }
    if ($pendingMessaging && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$messagingMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply messaging migration on isolated database.');
    }
    if ($pendingAddress && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$addressMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply address migration on isolated database.');
    }
    if ($pendingCatalog && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$catalogMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply static catalog migration on isolated database.');
    }
    if ($pendingPasswordSetup) {
        if (Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$passwordMigration], '--force' => true]) !== 0) {
            throw new RuntimeException('Cannot apply pending password classification on isolated database.');
        }
    }
    if (in_array('--pending-google', $argv, true)) {
        if (Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$googleMigration], '--force' => true]) !== 0) {
            throw new RuntimeException('Cannot apply pending Google migration on isolated database.');
        }
    }
    if ($pendingCompany && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$companyMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply company migration on test database.');
    }
    if ($pendingPositions && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$positionsMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply positions migration on test database.');
    }
    $testConfiguration = in_array('--auth', $argv, true) ? 'tests/Auth/phpunit.xml' : 'tests/Models/phpunit.xml';
    if ($pendingJobDrafts && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$jobDraftMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply pending draft migration on isolated database.');
    }
    if ($pendingCleanup && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$cleanupMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply unused-column cleanup on isolated database.');
    }
    if ($pendingJobDeletion && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$jobDeletionMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply job deletion migration on isolated database.');
    }
    if ($pendingApplicationArchive && Artisan::call('migrate', ['--database' => 'models_test', '--path' => [$applicationArchiveMigration], '--force' => true]) !== 0) {
        throw new RuntimeException('Cannot apply application archive migration on isolated database.');
    }
    $phpArguments = in_array('--with-gd', $argv, true) ? ['-d', 'extension=gd'] : [];
    $testArguments = in_array('--moderation', $argv, true) ? ['--filter', 'JobModerationTest|RecruiterJobTest|AdminPageTest|AuthenticationTest|PoliciesTest|GooglePreparationTest|GooglePasswordSetupTest|PasswordRecoveryTest'] : [];
    if (in_array('--matching', $argv, true)) {
        $testArguments = ['--filter', 'AIMatchingTest|AIJobAnalysisTest|ResumeAnalysisTest'];
    }
    if (in_array('--recommendation', $argv, true)) {
        $testArguments = ['--filter', 'AIRecommendationTest|AIMatchingTest'];
    }
    if (in_array('--evaluation', $argv, true)) {
        $testArguments = ['--filter', 'AIApplicationEvaluationTest|RecruiterApplicationsTest|AIMatchingTest|AIRecommendationTest|ResumeAnalysisTest'];
    }
    if (in_array('--screening', $argv, true)) {
        $testArguments = ['--filter', 'AIApplicationEvaluationTest|RecruiterApplicationsTest|CandidateApplicationsTest|RecruiterPageTest|PoliciesTest'];
    }
    if (in_array('--messaging', $argv, true)) {
        $testArguments = ['--filter', 'MessagingTest|CandidateApplicationsTest|RecruiterApplicationsTest|PoliciesTest'];
    }
    if (in_array('--cv-ocr', $argv, true)) {
        $testArguments = ['--filter', 'ResumeAnalysisTest|AIMatchingTest|AIApplicationEvaluationTest'];
    }
    if (in_array('--address', $argv, true)) {
        $testArguments = ['--filter', 'VietnamAddressTest|CompanyProfileTest|RecruiterJobTest|JobModerationTest|PoliciesTest'];
    }
    if (in_array('--cv-analysis', $argv, true)) {
        $testArguments = ['--filter', 'ResumeAnalysisTest|AuthenticationTest|PoliciesTest'];
    }
    if (in_array('--job-analysis', $argv, true)) {
        $testArguments = ['--filter', 'AIExtractionQualityTest|AIJobAnalysisTest|ResumeAnalysisTest|JobModerationTest|RecruiterJobTest'];
    }
    if (in_array('--static-catalog', $argv, true)) {
        $testArguments = ['--filter', 'StaticJobCatalogTest|CompanyProfileTest|RecruiterJobTest|JobModerationTest|AIJobAnalysisTest|ResumeAnalysisTest|CandidateSavedJobsTest|AdminJobsTest|AdminPageTest|JobDraftSchemaTest|JobDiscoveryTest|CandidatePreviewTest'];
    }
    if (in_array('--job-stability-live', $argv, true)) {
        $testArguments = ['--filter', 'test_synthetic_job_corpus_with_real_ollama'];
    }
    if (in_array('--job-review', $argv, true)) {
        $testArguments = ['--filter', 'RecruiterJobTest|JobModerationTest'];
    }
    if (in_array('--candidate-applications', $argv, true)) {
        $testArguments = ['--filter', 'CandidateApplicationsTest|CandidatePreviewTest|RecruiterJobTest|JobModerationTest|PoliciesTest|AuthenticationTest'];
    }
    if (in_array('--recruiter-applications', $argv, true)) {
        $testArguments = ['--filter', 'RecruiterApplicationsTest|RecruiterPageTest|CandidateApplicationsTest|RecruiterJobTest|PoliciesTest|AuthenticationTest'];
    }
    if (in_array('--saved-jobs', $argv, true)) {
        $testArguments = ['--filter', 'CandidateSavedJobsTest|CandidatePreviewTest|RecruiterJobTest|JobModerationTest|PoliciesTest|AuthenticationTest'];
    }
    if (in_array('--candidate-profile', $argv, true)) {
        $testArguments = ['--filter', 'CandidateProfileTest|CandidatePreviewTest|CandidateSavedJobsTest|AuthenticationTest|GoogleAuthenticationTest|GooglePasswordSetupTest|PasswordRecoveryTest'];
    }
    if (in_array('--recruiter-dashboard', $argv, true)) {
        $testArguments = ['--filter', 'RecruiterDashboardTest|RecruiterPageTest|AuthenticationTest|PoliciesTest'];
    }
    if (in_array('--admin-management', $argv, true)) {
        $testArguments = ['--filter', 'AdminManagementTest|AdminPageTest|RecruiterDashboardTest|RecruiterJobTest|JobModerationTest|AuthenticationTest|PoliciesTest'];
    }
    if (in_array('--admin-jobs', $argv, true)) {
        $testArguments = ['--filter', 'AdminJobsTest|AdminPageTest|AdminManagementTest|RecruiterJobTest|JobModerationTest'];
    }
    if (in_array('--job-deletion', $argv, true)) {
        $testArguments = ['--filter', 'RecruiterJobDeletionTest|RecruiterJobTest|JobModerationTest|AdminJobsTest|CandidateApplicationsTest|CandidateSavedJobsTest|AIRecommendationTest|AIJobAnalysisTest|AIApplicationEvaluationTest|MessagingTest|RecruiterDashboardTest'];
    }
    if (in_array('--application-archive', $argv, true)) {
        $testArguments = ['--filter', 'RecruiterApplicationsTest|RecruiterJobDeletionTest|RecruiterDashboardTest|CandidateApplicationsTest|AdminManagementTest|AIApplicationEvaluationTest|MessagingTest'];
    }
    if (in_array('--ai-experiment', $argv, true)) {
        $testArguments = ['--filter', 'AIExperimentTest', '--log-junit', 'docs/ai-experiments/live-tests.xml'];
    }
    if (in_array('--ai-experiment-regression', $argv, true)) {
        $testArguments = ['--filter', 'AIExtractionQualityTest|ResumeAnalysisTest|AIJobAnalysisTest|AIMatchingTest|AIRecommendationTest|AIApplicationEvaluationTest',
            '--log-junit', 'docs/ai-experiments/regression-tests.xml'];
    }
    if (in_array('--ai-queue-experiment', $argv, true)) {
        $testArguments = ['--filter', 'AIRecommendationQueueExperimentTest', '--log-junit', 'docs/ai-experiments/queue-tests.xml'];
    }
    if (in_array('--ai-hard-experiment', $argv, true)) {
        $testArguments = ['--filter', 'AIHardCasesExperimentTest', '--log-junit', 'docs/ai-experiments/hard-tests.xml'];
    }
    if (in_array('--required-skills', $argv, true)) {
        $testArguments = ['--filter', 'AIRequiredSkillsTest|AIMatchingTest|AIJobAnalysisTest|AIRecommendationTest|AIApplicationEvaluationTest|RecruiterJobTest|JobModerationTest|AIExtractionQualityTest|ResumeAnalysisTest'];
    }
    if (in_array('--job-skills-only', $argv, true)) {
        $testArguments = ['--filter', 'AIRequiredSkillsTest|test_semantic_only_result_is_saved|test_semantic_only_evaluation_is_saved|test_result_syncs_verified_skills|test_skills_formula_rounding'];
    }
    if (in_array('--ai-v2', $argv, true)) {
        $junit = in_array('--job-recheck', $argv, true) || in_array('--full-rerun', $argv, true)
            ? 'storage/logs/job-recheck-tests.xml' : 'docs/ai-experiments-v2/live-tests.xml';
        $testArguments = ['--filter', 'AIExperimentV2Test', '--log-junit', $junit];
    }
    if (in_array('--ai-v2-regression', $argv, true)) {
        $testArguments = ['--filter', 'AIRequiredSkillsTest|AIExtractionQualityTest|ResumeAnalysisTest|AIJobAnalysisTest|AIMatchingTest|AIRecommendationTest|AIApplicationEvaluationTest|CandidateApplicationsTest|JobModerationTest',
            '--log-junit', 'docs/ai-experiments-v2/regression-tests.xml'];
    }
    $process = new Process([PHP_BINARY, ...$phpArguments, 'vendor/phpunit/phpunit/phpunit', '--configuration', $testConfiguration, '--fail-on-empty-test-suite', ...$testArguments], base_path(), [
        'APP_ENV' => 'testing', 'DB_URL' => false, 'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => $database, 'DB_HOST' => $configuration['host'], 'DB_PORT' => (string) $configuration['port'],
        'DB_USERNAME' => $configuration['username'], 'DB_PASSWORD' => (string) $configuration['password'],
        'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'AI_JOB_LIVE_PROBE' => in_array('--job-stability-live', $argv, true) ? '1' : '0',
        'AI_EXPERIMENT_LIVE' => in_array('--ai-experiment', $argv, true) ? '1' : '0',
        'AI_QUEUE_EXPERIMENT' => in_array('--ai-queue-experiment', $argv, true) ? '1' : '0',
        'AI_HARD_EXPERIMENT' => in_array('--ai-hard-experiment', $argv, true) ? '1' : '0',
        'AI_EXPERIMENT_V2' => in_array('--ai-v2', $argv, true) ? '1' : '0',
        'AI_V2_JOB_RECHECK' => in_array('--job-recheck', $argv, true) ? '1' : '0',
        'AI_V2_FULL_RERUN' => in_array('--full-rerun', $argv, true) ? '1' : '0',
        'MAIL_MAILER' => 'array', 'MAIL_HOST' => 'smtp.test.invalid', 'MAIL_PORT' => '2525',
        'MAIL_USERNAME' => '', 'MAIL_PASSWORD' => '', 'MAIL_URL' => '', 'PASSWORD_RECOVERY_ENABLED' => 'false',
    ]);
    $process->setTimeout(in_array('--ai-experiment', $argv, true) || in_array('--ai-v2', $argv, true) ? 14400 : 300);
    $process->run(function (string $type, string $output): void {
        echo $output;
    });
    if (! $process->isSuccessful()) {
        throw new RuntimeException('Model test suite failed.');
    }
    if (schemaDefinitions($original) !== $before || $original->table('migrations')->orderBy('id')->get()->toJson() !== $migrationsBefore) {
        throw new RuntimeException('Original schema/history changed during test run.');
    }
    echo "PASS: tests used an isolated MariaDB database; original schema and migration history remain unchanged.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    $failed = true;
} finally {
    DB::purge('models_test');
    DB::setDefaultConnection($originalName);
    if (preg_match('/^viejob_models_test_[a-f0-9]{12}$/', $database)) {
        $original->statement("DROP DATABASE `$database`");
    }
}

exit(isset($failed) ? 1 : 0);
