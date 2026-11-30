<?php

namespace App\Domain\StampCards\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/** A reward a card unlocked (the full card, or a milestone stamp). */
class StampReward extends Model
{
    use BelongsToTenant, HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['label'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'redeemed_at' => 'datetime'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(StampCard::class, 'stamp_card_id');
    }

    public function isUsable(): bool
    {
        return $this->status === 'available' && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
