<?php

declare(strict_types=1);

// Invoked only by run.py with fresh, in-memory synthetic credentials on stdin.
// This runner deliberately does not weaken the SQLite TestDatabaseGuard.
use App\Models\{Assessment, AssessmentAttempt, QuestionBankItem, QuestionBankOption, Scene, TrainingModule, User, UserAnswer, UserTrainingProgress, VrDevice, VrSession};
use App\Services\{AssessmentService, RuntimeVersionService, VrSessionIntegrityService, VrSessionStartService};
use Illuminate\Support\Facades\{Artisan, DB, Http, Schema};

$root = dirname(__DIR__, 2);
$input = json_decode((string) fgets(STDIN), true, 512, JSON_THROW_ON_ERROR);
$cfg = $input['connection'];
$mode = $input['mode'];

function check(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function output(array $data): void { echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n"; flush(); }
function fingerprint(mixed $data): string
{
    $canonical = function ($value) use (&$canonical) {
        if (is_object($value)) { $value = (array) $value; }
        if (is_array($value)) {
            if (!array_is_list($value)) { ksort($value); }
            foreach ($value as &$item) { $item = $canonical($item); }
        }
        return $value;
    };
    return hash('sha256', json_encode($canonical($data), JSON_THROW_ON_ERROR));
}

try {
    check(($cfg['disposable'] ?? false) === true && preg_match('/^[a-f0-9]{16}$/', $cfg['run_id'] ?? '') === 1, 'Disposable identity missing.');
    check($cfg['host'] === '127.0.0.1' && $cfg['port'] >= 1024 && $cfg['port'] <= 65535, 'Non-loopback target refused.');
    check($cfg['database'] === 'phvr_w0_testing_'.$cfg['run_id'] && $cfg['hostname'] === 'phvr-w0-'.$cfg['run_id'], 'Testing identity mismatch.');
    check($cfg['username'] === 'phvr_w0' && strlen($cfg['password']) === 64, 'Synthetic account required.');
    foreach (['.env', '.env.testing', 'bootstrap/cache/config.php'] as $path) { check(!is_file($root.'/'.$path), 'Local environment/config cache refused.'); }
    foreach ((getenv() ?: []) as $key => $value) {
        check(!str_starts_with($key, 'DB_') && $key !== 'APP_CONFIG_CACHE', 'Inherited database/config overrides refused.');
    }
    $pdo = new PDO("mysql:host=127.0.0.1;port={$cfg['port']};dbname={$cfg['database']};charset=utf8mb4", $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
    $identity = $pdo->query('SELECT DATABASE() db, @@hostname hostname, @@version version, @@server_uuid server_uuid, CONNECTION_ID() connection_id, CURRENT_USER() account, @@transaction_isolation isolation_level')->fetch(PDO::FETCH_ASSOC);
    check($identity['db'] === $cfg['database'] && $identity['hostname'] === $cfg['hostname'] && (int) $identity['version'] >= 8, 'Server identity/version mismatch.');
    check(str_starts_with($identity['account'], 'phvr_w0@'), 'Root or real account refused.');
    if ($mode === 'probe') {
        check(count($pdo->query('SHOW TABLES')->fetchAll()) === 0, 'Schema was not empty before rehearsal.');
        $pdo->exec('CREATE TABLE _phvr_disposable_guard (run_id CHAR(16) PRIMARY KEY) ENGINE=InnoDB');
        $pdo->prepare('INSERT INTO _phvr_disposable_guard VALUES (?)')->execute([$cfg['run_id']]);
        output(['ok' => true, 'empty_schema_before_marker' => true, 'identity' => $identity]);
        exit(0);
    }
    check($identity['server_uuid'] === $cfg['server_uuid'], 'Server instance changed.');
    check($pdo->query('SELECT run_id FROM _phvr_disposable_guard')->fetchColumn() === $cfg['run_id'], 'Disposable marker mismatch.');
    $pdo = null;
    $env = ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('x', 32)),
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $cfg['port'], 'DB_DATABASE' => $cfg['database'],
        'DB_USERNAME' => $cfg['username'], 'DB_PASSWORD' => $cfg['password'], 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'null', 'BCRYPT_ROUNDS' => '4'];
    foreach ($env as $key => $value) { putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value; }
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Http::preventStrayRequests();
    check(app()->environment('testing') && DB::connection()->getDriverName() === 'mysql' && DB::connection()->getDatabaseName() === $cfg['database'], 'Resolved configuration mismatch.');
    check(DB::selectOne('SELECT @@server_uuid uuid')->uuid === $cfg['server_uuid'], 'Resolved connection points elsewhere.');

    if ($mode === 'migrate') {
        $files = glob($root.'/database/migrations/*.php'); sort($files);
        $pre = array_values(array_filter($files, fn ($f) => basename($f) < '2026_09_07'));
        $assessmentMigrations = array_values(array_filter($files, fn ($f) => basename($f) >= '2026_09_07' && basename($f) < '2026_09_10'));
        $vrMigrations = array_values(array_filter($files, fn ($f) => basename($f) >= '2026_09_10'));
        $migrate = function (array $paths): string {
            check(Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]) === 0, 'Migration failed.');
            return Artisan::output();
        };
        $log = $migrate($pre);
        $user = User::factory()->create(['name' => 'Synthetic legacy', 'email' => 'legacy@example.invalid']);
        $module = TrainingModule::factory()->create(['slug' => 'synthetic-legacy']);
        $assessment = Assessment::create(['module_id' => $module->id, 'type' => App\Enums\AssessmentType::PRETEST->value, 'title' => 'Synthetic legacy', 'status' => 'active', 'number_of_questions_to_take' => 1, 'passing_score' => 80, 'time_limit_minutes' => 15]);
        foreach (['in_progress', 'failed', 'completed'] as $status) {
            DB::table('assessment_attempts')->insert(['assessment_id' => $assessment->id, 'user_id' => $user->id,
                'status' => $status, 'score' => $status === 'in_progress' ? null : 0, 'passed' => false,
                'started_at' => '2026-01-01 00:00:00', 'completed_at' => $status === 'in_progress' ? null : '2026-01-01 00:01:00']);
        }
        $scene = Scene::create(['training_module_id' => $module->id, 'slug' => 'synthetic-legacy', 'title' => 'Synthetic legacy']);
        $step = $scene->steps()->create(['slug' => 'legacy-step', 'title' => 'Legacy']);
        foreach (['playing', 'interrupted', 'completed'] as $status) {
            $id = DB::table('vr_sessions')->insertGetId(['user_id' => $user->id, 'training_module_id' => $module->id, 'scene_id' => $scene->id,
                'platform' => 'webxr', 'session_status' => $status, 'total_score' => 0, 'started_at' => '2026-01-01 00:00:00',
                'completed_at' => $status === 'completed' ? '2026-01-01 00:01:00' : null]);
            if ($status === 'completed') {
                foreach ([1, 2] as $_) { DB::table('vr_step_completions')->insert(['vr_session_id' => $id, 'scene_step_id' => $step->id, 'score' => 0, 'completed_at' => '2026-01-01 00:01:00']); }
            }
        }
        $before = [];
        foreach (['assessment_attempts', 'vr_sessions', 'vr_step_completions'] as $table) { $before[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(); }
        $log .= $migrate($assessmentMigrations);
        check(DB::table('assessment_question_snapshots')->count() === 0, 'Historical snapshots fabricated.');
        // Safe only here: the synthetic fixture has no captured snapshots/provenance yet.
        foreach (array_reverse($assessmentMigrations) as $file) { (require $file)->down(); }
        foreach ($assessmentMigrations as $file) { (require $file)->up(); }
        $log .= $migrate($vrMigrations);
        foreach ($before as $table => $rows) {
            $after = DB::table($table)->select(array_keys($rows[0]))->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
            check($after === $rows, 'Legacy values changed in '.$table);
        }
        foreach (['snapshot_version', 'snapshot_status', 'scoring_config_json', 'context_module_id', 'superseded_at'] as $column) { check(DB::table('assessment_attempts')->whereNotNull($column)->count() === 0, 'Legacy backfill detected.'); }
        foreach (['completion_verified_at', 'completion_facts_json', 'score_provenance', 'completion_rule_snapshot'] as $column) { check(DB::table('vr_sessions')->whereNotNull($column)->count() === 0, 'VR legacy backfill detected.'); }
        foreach ($vrMigrations as $file) {
            $refused = false;
            try { (require $file)->down(); } catch (LogicException $e) { $refused = true; }
            check($refused, 'VR destructive rollback was not refused.');
        }
        $log .= $migrate($files); // recorded migrations must be an idempotent no-op.
        check(DB::table('migrations')->count() === count($files), 'Migration count mismatch.');
        output(['ok' => true, 'migration_count' => count($files), 'pre_integrity_count' => count($pre), 'assessment_migrations' => count($assessmentMigrations),
            'vr_migrations' => count($vrMigrations), 'legacy_rows' => array_map('count', $before), 'legacy_sha256' => fingerprint($before),
            'legacy_preserved' => true, 'assessment_empty_snapshot_down_up' => 'PASS', 'vr_down_refuses_fact_loss' => 'PASS', 'rerun_noop' => 'PASS', 'log' => $log]);
        exit(0);
    }

    if ($mode === 'version_identity') {
        $service = app(RuntimeVersionService::class);
        $legacy = VrSession::query()->where('session_status', 'playing')->firstOrFail();
        $newSession = VrSession::create(['user_id' => $legacy->user_id, 'training_module_id' => $legacy->training_module_id,
            'scene_id' => $legacy->scene_id, 'session_status' => 'playing', 'started_at' => now()]
            + app(VrSessionIntegrityService::class)->captureRule($legacy->scene));
        $identity = ['package_key' => 'pharmvr-webxr', 'package_version' => 'synthetic-w1-only',
            'scene_slug' => $legacy->scene->slug, 'scene_version' => 'synthetic-scene-1',
            'content_version_ref' => null, 'evidence_version_ref' => null];
        $version = $service->publish($identity);
        check($version->identity_hash === $service->hash($identity), 'Published hash mismatch.');
        check($service->publish($identity)->id === $version->id, 'Publish retry changed identity.');
        check(DB::table('vr_sessions')->whereNotNull('runtime_version_id')->count() === 0, 'Legacy sessions were backfilled.');
        $service->bindSession($newSession, $version);
        check($newSession->fresh()->runtime_version_id === $version->id, 'Session link missing.');
        check(DB::table('vr_sessions')->whereNotNull('runtime_version_id')->count() === 1, 'Other historical sessions changed.');
        check($legacy->fresh()->runtime_version_id === null, 'Legacy session was linked.');
        $legacyRefused = false;
        try { $service->bindSession($legacy, $version); } catch (LogicException $e) { $legacyRefused = true; }
        check($legacyRefused, 'Unsnapshotted legacy session was version-linked.');
        $refused = false;
        try { $version->update(['scene_version' => 'tampered']); } catch (LogicException $e) { $refused = true; }
        check($refused, 'Published identity changed.');
        output(['ok' => true, 'mysql_version' => DB::selectOne('SELECT VERSION() version')->version,
            'published_hash' => $version->identity_hash, 'publish_retry_idempotent' => true,
            'session_link_captured' => true, 'other_legacy_sessions_untouched' => true,
            'unsnapshotted_legacy_bind_refused' => true,
            'published_mutation_refused' => true]);
        exit(0);
    }

    if ($mode === 'fixtures') {
        $user = User::factory()->create(['name' => 'Synthetic concurrency', 'email' => 'concurrency@example.invalid', 'role' => 'student']);
        $module = TrainingModule::factory()->create(['slug' => 'synthetic-w0', 'is_active' => true]);
        $assessment = Assessment::create(['module_id' => $module->id, 'type' => App\Enums\AssessmentType::PRETEST->value, 'title' => 'Synthetic only', 'status' => 'active',
            'number_of_questions_to_take' => 2, 'passing_score' => 80, 'time_limit_minutes' => 15, 'randomize_questions' => true, 'randomize_options' => true]);
        foreach ([1, 2] as $i) {
            $q = QuestionBankItem::create(['module_id' => $module->id, 'question_text' => 'Synthetic question '.$i, 'usage_scope' => App\Enums\AssessmentType::PRETEST->value, 'difficulty' => 'medium', 'is_active' => true]);
            foreach (['A', 'B'] as $j => $key) { QuestionBankOption::create(['question_bank_item_id' => $q->id, 'option_key' => $key, 'option_text' => 'Synthetic '.$key, 'is_correct' => $key === 'A', 'sort_order' => $j]); }
        }
        $scenes = [];
        foreach (['one', 'two', 'three'] as $slug) {
            $scene = Scene::create(['training_module_id' => $module->id, 'slug' => 'synthetic-w0-'.$slug, 'title' => 'Synthetic '.$slug, 'is_active' => true]);
            foreach (['A', 'B'] as $step) { $scene->steps()->create(['slug' => $step, 'title' => $step, 'is_required' => true]); }
            $scenes[] = $scene->id;
        }
        $device = VrDevice::factory()->create(['user_id' => $user->id, 'status' => 'active', 'last_seen_at' => now()]);
        output(['ok' => true, 'user_id' => $user->id, 'module_id' => $module->id, 'assessment_id' => $assessment->id, 'scene_ids' => $scenes, 'device_id' => $device->id]); exit(0);
    }

    $args = $input['args'] ?? [];
    if ($mode === 'worker') {
        $connectionId = DB::selectOne('SELECT CONNECTION_ID() id')->id;
        $lock = null;
        // Test-only contention: pause after first real FOR UPDATE has acquired its lock.
        // Both workers are released together; this exposes overlapping lock waits.
        DB::listen(function ($query) use (&$lock) {
            if ($lock === null && str_contains(strtolower($query->sql), 'for update')) {
                $lock = ['acquired_at' => microtime(true), 'query_ms' => $query->time];
                usleep(350000);
            }
        });
        output(['ready' => true, 'pid' => getmypid(), 'connection_id' => $connectionId]);
        check(trim((string) fgets(STDIN)) === 'GO', 'Concurrency barrier not released.');
        $start = microtime(true);
        try {
            $result = perform($args);
            output(['ok' => true, 'pid' => getmypid(), 'connection_id' => $connectionId, 'started_at' => $start, 'finished_at' => microtime(true), 'first_lock' => $lock, 'result' => $result]);
        } catch (Throwable $e) {
            $status = method_exists($e, 'httpStatus') ? $e->httpStatus() : $e->getCode();
            output(['ok' => false, 'pid' => getmypid(), 'connection_id' => $connectionId, 'started_at' => $start, 'finished_at' => microtime(true), 'first_lock' => $lock, 'exception' => get_class($e), 'status' => $status, 'message' => $e->getMessage()]);
        }
        exit(0);
    }
    if ($mode === 'operation') { output(['ok' => true, 'result' => perform($args)]); exit(0); }
    if ($mode === 'inspect') {
        $tables = [];
        foreach (['assessment_attempts', 'assessment_question_snapshots', 'user_answers', 'vr_sessions', 'vr_step_completions', 'vr_session_events', 'user_training_progress'] as $table) {
            $q = DB::table($table)->orderBy('id');
            if (in_array($table, ['assessment_attempts', 'vr_sessions', 'user_training_progress'])) { $q->where('user_id', $args['user_id']); }
            $tables[$table] = $q->get()->all();
        }
        output(['ok' => true, 'tables' => $tables]); exit(0);
    }
    if ($mode === 'constraints') {
        $attempt = AssessmentAttempt::with('questionSnapshots')->findOrFail($args['attempt_id']);
        $snapshot = $attempt->questionSnapshots->first()->getAttributes(); unset($snapshot['id']);
        $duplicateRejected = false;
        try { DB::table('assessment_question_snapshots')->insert($snapshot); } catch (Illuminate\Database\QueryException $e) { $duplicateRejected = $e->errorInfo[1] === 1062; }
        check($duplicateRejected, 'Snapshot unique index did not reject duplicate.');
        $progress = DB::table('user_training_progress')->where('user_id', $args['user_id'])->first();
        $row = (array) $progress; unset($row['id']); $progressRejected = false;
        try { DB::table('user_training_progress')->insert($row); } catch (Illuminate\Database\QueryException $e) { $progressRejected = $e->errorInfo[1] === 1062; }
        check($progressRejected, 'Progress unique index did not reject duplicate.');
        output(['ok' => true, 'snapshot_unique_1062' => true, 'progress_unique_1062' => true,
            'index_inventory' => collect(['assessment_question_snapshots', 'user_answers', 'vr_step_completions', 'user_training_progress'])
                ->mapWithKeys(fn ($table) => [$table => Schema::getIndexes($table)])->all()]); exit(0);
    }
    throw new RuntimeException('Unknown runner mode.');
} catch (Throwable $e) {
    // Never output connection credentials, DSN or inherited configuration.
    $message = str_replace([$cfg['password'] ?? '', $cfg['root_password'] ?? ''], '[redacted]', $e->getMessage());
    output(['ok' => false, 'exception' => get_class($e), 'message' => $message, 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
    exit(1);
}

function perform(array $a): array
{
    $assessment = app(AssessmentService::class);
    $vr = app(VrSessionIntegrityService::class);
    switch ($a['op']) {
        case 'assessment_start':
            $attempt = $assessment->startAttempt($a['user_id'], Assessment::findOrFail($a['assessment_id']));
            return ['id' => $attempt->id, 'started_at' => $attempt->getRawOriginal('started_at'), 'attempt_number' => AssessmentAttempt::where('user_id', $attempt->user_id)->where('assessment_id', $attempt->assessment_id)->where('id', '<=', $attempt->id)->count(),
                'snapshots' => $attempt->questionSnapshots()->orderBy('position')->get()->map(fn ($s) => ['id' => $s->id, 'question_id' => $s->original_question_id, 'position' => $s->position, 'options' => $s->options_json])->all()];
        case 'assessment_submit':
            $attempt = $assessment->submitAttempt(AssessmentAttempt::findOrFail($a['attempt_id']), $a['answers']);
            return ['id' => $attempt->id, 'score' => $attempt->score, 'status' => $attempt->status, 'passed' => (bool) $attempt->passed, 'fingerprint' => $attempt->submission_fingerprint, 'completed_at' => $attempt->getRawOriginal('completed_at')];
        case 'assessment_submit_rollback':
            $failing = new class extends AssessmentService {
                protected function syncTrainingProgress(AssessmentAttempt $attempt, bool $passed): void
                {
                    parent::syncTrainingProgress($attempt, $passed);
                    throw new RuntimeException('Synthetic failure after assessment progress write.');
                }
            };
            $failing->submitAttempt(AssessmentAttempt::findOrFail($a['attempt_id']), $a['answers']);
            throw new RuntimeException('Failure injection did not fire.');
        case 'vr_start':
            $session = app(VrSessionStartService::class)->start(User::findOrFail($a['user_id']), Scene::findOrFail($a['scene_id']),
                isset($a['device_id']) ? VrDevice::findOrFail($a['device_id']) : null, $a['replace_id'] ?? null);
            return ['id' => $session->id, 'rule_hash' => $session->completion_rule_hash, 'started_at' => $session->getRawOriginal('started_at'), 'status' => $session->session_status];
        case 'step': return $vr->step(VrSession::findOrFail($a['session_id']), $a['user_id'], $a['device_id'] ?? null, ['step_slug' => $a['slug'], 'score' => $a['score'] ?? 0]);
        case 'finish': return $vr->finish(VrSession::findOrFail($a['session_id']), $a['user_id'], $a['device_id'] ?? null, $a['telemetry'] ?? []);
        case 'finish_rollback':
            $failing = new class extends VrSessionIntegrityService {
                protected function syncJourney(VrSession $session, Scene $scene): void
                {
                    parent::syncJourney($session, $scene);
                    throw new RuntimeException('Synthetic failure after VR progress write.');
                }
            };
            return $failing->finish(VrSession::findOrFail($a['session_id']), $a['user_id'], $a['device_id'] ?? null, []);
        case 'interrupt':
            return $vr->write(VrSession::findOrFail($a['session_id']), $a['user_id'], $a['device_id'] ?? null, function ($session) {
                $session->update(['session_status' => 'interrupted', 'interrupted_at' => now()]); return ['id' => $session->id];
            }, false);
        default: throw new RuntimeException('Unknown operation.');
    }
}
