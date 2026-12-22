<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\BillingLedgerService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:update-next-billing')]
#[Description('Gera ocorrências previstas, sem confirmar pagamentos')]
class UpdateNextBilling extends Command
{
    public function __construct(private BillingLedgerService $ledger)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $processed = 0;

        Subscription::query()->with('user')
            ->where('is_active', true)
            ->chunkById(100, function ($subscriptions) use (&$processed) {
                foreach ($subscriptions as $subscription) {
                    if (!$subscription->user) {
                        continue;
                    }
                    $through = BillingLedgerService::todayFor($subscription->user)->addDays(90);
                    $this->ledger->generateThrough($subscription, $through);
                    $processed++;
                }
            });

        $this->info("{$processed} compromisso(s) processado(s). Nenhum pagamento confirmado.");

        return self::SUCCESS;
    }
}
