<?php

namespace App\Domain\StampCards\Models;

use App\Domain\StampCards\Support\CardDesign;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/** A salon's stamp card programme: what earns a stamp, the reward, and how the card looks. */
class StampProgram extends Model
{
    use BelongsToTenant, HasTranslations;

    public const MIN_STAMPS = 3;

    public const MAX_STAMPS = 20;

    public const MAX_PER_SALON = 6;

    protected $guarded = ['id'];

    public array $translatable = ['name', 'reward', 'terms'];

    protected function casts(): array
    {
        return [
            'milestones' => 'array', 'service_ids' => 'array', 'category_ids' => 'array', 'design' => 'array',
            'is_active' => 'boolean', 'auto_issue' => 'boolean', 'stamps_required' => 'integer', 'min_spend' => 'integer',
        ];
    }

    public function cards(): HasMany
    {
        return $this->hasMany(StampCard::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Normalized design (defaults filled in, unknown values dropped). */
    public function look(): array
    {
        return CardDesign::normalize((array) $this->design);
    }

    /** @return array<int, array{en: string, ar: string}> stamp position => label, for milestones before the last stamp */
    public function milestoneLabels(): array
    {
        return collect((array) $this->milestones)
            ->filter(fn ($m) => (int) ($m['at'] ?? 0) >= 1 && (int) $m['at'] < $this->stamps_required && filled(data_get($m, 'label.en') ?? data_get($m, 'label.ar')))
            ->mapWithKeys(fn ($m) => [(int) $m['at'] => ['en' => (string) (data_get($m, 'label.en') ?: data_get($m, 'label.ar')), 'ar' => (string) (data_get($m, 'label.ar') ?: data_get($m, 'label.en'))]])
            ->sortKeys()->all();
    }
}
