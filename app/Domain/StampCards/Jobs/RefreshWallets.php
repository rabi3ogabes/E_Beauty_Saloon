<?php

namespace App\Domain\StampCards\Jobs;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Wallet\WalletManager;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Push a changed card to Apple Wallet (APNs) and Google Wallet. Collapses bursts: one refresh per card at a time. */
class RefreshWallets implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 30;

    public function __construct(public int $tenantId, public int $cardId) {}

    public function uniqueId(): string
    {
        return 'stamp-card-wallet:'.$this->cardId;
    }

    public function handle(TenantContext $context, WalletManager $wallets): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (! $tenant) {
            return;
        }
        $context->run($tenant, function () use ($wallets) {
            if ($card = StampCard::with('program', 'client')->find($this->cardId)) {
                $wallets->refresh($card);
            }
        });
    }
}
