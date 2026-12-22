<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\BillingLedgerService;
use Carbon\CarbonImmutable;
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
        $through = CarbonImmutable::today('America/Sao_Paulo')->addDays(90);
        $processed = 0;

        Subscription::query()
            ->where('is_active', true)
            ->chunkById(100, function ($subscriptions) use ($through, &$processed) {
                foreach ($subscriptions as $subscription) {
                    $this->ledger->generateThrough($subscription, $through);
                    $processed++;
                }
            });

        $this->info("{$processed} compromisso(s) processado(s). Nenhum pagamento confirmado.");

        return self::SUCCESS;
    }
}
