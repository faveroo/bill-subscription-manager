<?php

use App\Models\BillingCycle;
use App\Models\User;
use App\Services\BillingLedgerService;
use App\Services\ImportReversalService;
use App\Services\LedgerExportService;
use App\Services\ReviewedImportService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Fail closed before Laravel boots: this executable is for dedicated CI
// services only. Never run against an existing or production database.
$mode = $argv[1] ?? '';
$port = getenv('DB_PORT');
if (getenv('CI') !== 'true'
    || getenv('VENCILO_POSTGRES_REHEARSAL') !== '1'
    || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'pgsql'
    || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_DATABASE') !== 'vencilo_ci'
    || getenv('DB_USERNAME') !== 'vencilo_ci'
    || getenv('DB_URL') !== ''
    || !in_array($mode, ['seed', 'verify'], true)
    || !in_array($port, ['54321', '54322'], true)
    || ($mode === 'seed' && $port !== '54321')) {
    throw new RuntimeException('Refusing to run outside the isolated PostgreSQL CI rehearsal.');
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireEvidence(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

requireEvidence($app->environment('testing') && DB::getDriverName() === 'pgsql'
    && DB::getDatabaseName() === 'vencilo_ci' && DB::getConfig('host') === '127.0.0.1'
    && (string) DB::getConfig('port') === $port && DB::getConfig('username') === 'vencilo_ci'
    && !DB::getConfig('url'), 'Unexpected effective database configuration.');

const OWNER = 'recovery-owner@example.invalid';
const OTHER = 'recovery-other@example.invalid';
const FIXTURE_PASSWORD = 'synthetic-ci-recovery-only';
$ledger = app(BillingLedgerService::class);
$imports = app(ReviewedImportService::class);
$reversal = app(ImportReversalService::class);

if ($mode === 'seed') {
    requireEvidence(User::count() === 0 && DB::table('subscriptions')->count() === 0, 'Source database must be empty.');
    $owner = User::create(['name' => 'CI owner', 'email' => OWNER, 'password' => FIXTURE_PASSWORD]);
    $other = User::create(['name' => 'CI other', 'email' => OTHER, 'password' => FIXTURE_PASSWORD]);
    $owner->forceFill(['billing_reminders_enabled' => true, 'billing_reminder_timezone' => 'America/Sao_Paulo'])->save();
    $today = BillingLedgerService::todayFor($owner);
    $cycle = BillingCycle::where('name', 'Mensal')->firstOrFail()->id;
    $batch = function (User $user, string $name, int $amount) use ($imports, $cycle, $today): array {
        $data = [
            'batch_id' => (string) Str::uuid(),
            'rows' => [[
                'name' => $name, 'amount_cents' => $amount,
                'billing_cycle_id' => $cycle, 'first_due_date' => $today->subDays(3)->toDateString(),
                'installment_count' => 3,
            ]],
        ];
        $result = $imports->store($user, $data);
        requireEvidence($result->getStatusCode() === 201, 'Synthetic import failed.');
        return [$data, $user->subscriptions()->findOrFail($result->getData(true)['subscription_ids'][0])];
    };

    [$data, $paidSub] = $batch($owner, 'CI owner commitment', 1299);
    requireEvidence($imports->store($owner, $data)->getData(true)['replayed'] === true, 'Import replay was not idempotent.');
    [$reverseBatch, $reverseSub] = $batch($owner, 'CI reversed commitment', 999);
    [, $otherSub] = $batch($other, 'CI foreign commitment', 2500);
    foreach ([$paidSub, $reverseSub, $otherSub] as $sub) {
        $ledger->generateThrough($sub, $today->addMonths(3));
    }
    $ledger->confirmPayment($owner, $paidSub->occurrences()->oldest('installment_index')->firstOrFail()->id, 1300);
    requireEvidence($reversal->reverse($owner, $reverseBatch['batch_id'])->getStatusCode() === 200, 'Synthetic reversal failed.');

    // Local database metadata only; no scheduler, mailer or network delivery.
    $owner->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => 'recovery-fixture',
        'data' => ['synthetic' => true], 'read_at' => null,
    ]);
    exit(0);
}

$owner = User::where('email', OWNER)->firstOrFail();
$other = User::where('email', OTHER)->firstOrFail();
requireEvidence(Auth::validate(['email' => OWNER, 'password' => FIXTURE_PASSWORD]), 'Restored credentials failed.');
requireEvidence($owner->billing_reminders_enabled && $owner->billing_reminder_timezone === 'America/Sao_Paulo', 'Restored settings changed.');
$records = app(LedgerExportService::class);
$ownedRecords = $records->records($owner);
$foreignRecords = $records->records($other);
requireEvidence(!str_contains(json_encode($ownedRecords, JSON_THROW_ON_ERROR), 'CI foreign commitment')
    && !str_contains(json_encode($foreignRecords, JSON_THROW_ON_ERROR), 'CI owner commitment'), 'Tenant data leaked.');
$tables = ['users', 'subscriptions', 'billing_occurrences', 'billing_history', 'subscription_price_history', 'notifications', 'reviewed_imports'];
$counts = [];
foreach ($tables as $table) {
    $counts[$table] = DB::table($table)->count();
}
requireEvidence($counts['users'] === 2 && $counts['subscriptions'] === 3
    && $counts['billing_occurrences'] === 9 && $counts['subscription_price_history'] === 3
    && $counts['notifications'] === 1 && $counts['reviewed_imports'] === 3, 'Unexpected restored fixture counts.');
$payments = DB::table('billing_occurrences')->whereNotNull('paid_at');
$paidCount = (clone $payments)->count();
$paidCents = (int) (clone $payments)->sum('paid_amount_cents');
requireEvidence($paidCount === 1 && $paidCents === 1300
    && DB::table('billing_history')->where('type', 'P')->count() === 1,
    'Confirmed payment evidence changed.');
$reversed = $owner->subscriptions()->whereNotNull('import_reversed_at')->sole();
requireEvidence(!$reversed->is_active && $reversed->occurrences()->whereNotNull('voided_at')->count() === 3
    && DB::table('reviewed_imports')->whereNotNull('reversed_at')->count() === 1
    && DB::table('reviewed_imports')->whereNotNull('snapshot_hashes')->count() === 3,
    'Import reversal evidence changed.');
$ownerReceipt = DB::table('reviewed_imports')->where('user_id', $owner->id)->whereNull('reversed_at')->sole();
$ownedSub = $owner->subscriptions()->whereNull('import_reversed_at')->sole();
requireEvidence($ownedSub->occurrences()->whereNotNull('paid_at')->count() === 1
    && $other->subscriptions()->sole()->occurrences()->whereNotNull('paid_at')->count() === 0,
    'Restored tenant payment isolation changed.');
echo json_encode([
    'counts' => $counts, 'confirmed_payment_count' => $paidCount, 'confirmed_payment_cents' => $paidCents,
    'export_sha256' => hash('sha256', json_encode([$ownedRecords, $foreignRecords], JSON_THROW_ON_ERROR)),
    'receipt_fingerprint' => $ownerReceipt->fingerprint, 'settings_preserved' => true, 'auth_validated' => true,
    'tenant_isolation' => true, 'reversal_preserved' => true,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
