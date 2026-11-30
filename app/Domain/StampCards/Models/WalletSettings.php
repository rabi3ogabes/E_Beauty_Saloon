<?php

namespace App\Domain\StampCards\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Platform-wide Apple Wallet + Google Wallet credentials (a single row). The certificate, its password and the
 * Google service account are encrypted at rest and never leave the server.
 */
class WalletSettings extends Model
{
    protected $table = 'wallet_settings';

    protected $guarded = ['id'];

    protected $hidden = ['apple_certificate', 'apple_certificate_password', 'google_service_account'];

    protected function casts(): array
    {
        return [
            'apple_enabled' => 'boolean',
            'google_enabled' => 'boolean',
            'apple_certificate' => 'encrypted',
            'apple_certificate_password' => 'encrypted',
            'google_service_account' => 'encrypted:array',
            'apple_certificate_expires_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    private static ?self $cached = null;

    public static function current(): self
    {
        return self::$cached ??= (static::query()->first() ?? new static);
    }

    public static function forget(): void
    {
        self::$cached = null;
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::forget());
    }
}
