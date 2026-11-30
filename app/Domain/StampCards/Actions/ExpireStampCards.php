<?php

namespace App\Domain\StampCards\Actions;

use App\Domain\StampCards\Events\StampCardChanged;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Models\StampReward;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/** Nightly: stamps lapse after the programme's inactivity window; rewards past their date close. */
class ExpireStampCards
{
    public function __construct(protected StampLedger $ledger) {}

    public function handle(): int
    {
        $count = 0;
        StampReward::withoutGlobalScopes()->where('status', 'available')->whereNotNull('expires_at')->where('expires_at', '<', now())
            ->chunkById(200, function ($rewards) use (&$count) {
                foreach ($rewards as $reward) {
                    $reward->update(['status' => 'expired']);
                    StampCardChanged::dispatch($reward->stamp_card_id, $reward->tenant_id);
                    $count++;
                }
            });

        StampProgram::withoutGlobalScopes()->whereNotNull('stamp_validity_days')->where('stamp_validity_days', '>', 0)->get()
            ->each(function (StampProgram $program) use (&$count) {
                $tenant = Tenant::find($program->tenant_id);
                if (! $tenant) {
                    return;
                }
                app(TenantContext::class)->run($tenant, function () use ($program, &$count) {
                    StampCard::query()->where('stamp_program_id', $program->id)->where('stamps', '>', 0)
                        ->where('last_stamp_at', '<', now()->subDays((int) $program->stamp_validity_days))
                        ->chunkById(200, function ($cards) use (&$count) {
                            foreach ($cards as $card) {
                                $this->ledger->expireStamps($card) && $count++;
                            }
                        });
                });
            });

        return $count;
    }
}
