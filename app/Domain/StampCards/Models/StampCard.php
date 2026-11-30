<?php

namespace App\Domain\StampCards\Models;

use App\Domain\CRM\Models\Client;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** One client's card in a programme. The token is the public link; the code is typed at the desk. */
class StampCard extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_stamp_at' => 'datetime', 'wallet_added_at' => 'datetime', 'stamps' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $card) {
            $card->serial ??= (string) Str::uuid();
            $card->token ??= Str::random(40);
            $card->auth_token ??= Str::random(40);
            $card->code ??= self::newCode();
        });
    }

    /** 8 unambiguous characters, shown as XXXX-XXXX. */
    public static function newCode(): string
    {
        $alphabet = 'ACDEFGHJKMNPQRTUVWXY3479';
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    public function formattedCode(): string
    {
        return substr($this->code, 0, 4).'-'.substr($this->code, 4);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(StampProgram::class, 'stamp_program_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(StampEvent::class)->latest('id');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(StampReward::class);
    }

    public function availableRewards(): HasMany
    {
        return $this->rewards()->where('status', 'available')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    /** The public card page on the salon's own domain. */
    public function url(): string
    {
        return ($this->tenant ?? tenant())->url('/card/'.$this->token);
    }
}
