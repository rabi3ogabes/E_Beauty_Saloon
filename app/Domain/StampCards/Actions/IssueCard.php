<?php

namespace App\Domain\StampCards\Actions;

use App\Domain\CRM\Models\Client;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampEvent;
use App\Domain\StampCards\Models\StampProgram;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/** Give a client a card in a programme (idempotent: one card per client per programme). */
class IssueCard
{
    public function handle(StampProgram $program, Client $client, ?User $by = null, string $source = 'staff'): StampCard
    {
        $existing = StampCard::withoutGlobalScopes()->where('stamp_program_id', $program->id)->where('client_id', $client->id)->first();
        if ($existing) {
            return $existing;
        }
        try {
            $card = StampCard::create(['tenant_id' => $program->tenant_id, 'stamp_program_id' => $program->id, 'client_id' => $client->id]);
        } catch (UniqueConstraintViolationException) {
            return StampCard::withoutGlobalScopes()->where('stamp_program_id', $program->id)->where('client_id', $client->id)->firstOrFail();
        }
        StampEvent::create([
            'tenant_id' => $card->tenant_id, 'stamp_card_id' => $card->id, 'type' => 'issue', 'qty' => 0,
            'source' => $source, 'user_id' => $by?->id, 'balance_after' => 0,
        ]);

        return $card->setRelation('program', $program);
    }
}
