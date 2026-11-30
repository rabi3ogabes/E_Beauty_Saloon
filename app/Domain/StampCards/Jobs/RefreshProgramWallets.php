<?php

namespace App\Domain\StampCards\Jobs;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Models\WalletRegistration;
use App\Domain\StampCards\Wallet\WalletManager;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** After the owner edits a card's design: update the Google class, then refresh every card already in a wallet. */
class RefreshProgramWallets implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $uniqueFor = 120;

    public function __construct(public int $tenantId, public int $programId) {}

    public function uniqueId(): string
    {
        return 'stamp-program-wallet:'.$this->programId;
    }

    public function handle(TenantContext $context, WalletManager $wallets): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (! $tenant || (! $wallets->apple()->enabled() && ! $wallets->google()->enabled())) {
            return;
        }
        $context->run($tenant, function () use ($wallets) {
            $program = StampProgram::find($this->programId);
            if (! $program) {
                return;
            }
            if ($wallets->google()->enabled()) {
                try {
                    $wallets->google()->updateClass($program);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            StampCard::where('stamp_program_id', $program->id)
                ->where(fn ($q) => $q->whereNotNull('google_object_id')->orWhereIn('serial', WalletRegistration::select('serial')))
                ->select('id')->chunkById(200, function ($cards) {
                    foreach ($cards as $card) {
                        RefreshWallets::dispatch($this->tenantId, $card->id);
                    }
                });
        });
    }
}
