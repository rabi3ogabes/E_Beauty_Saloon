<?php

namespace App\Domain\StampCards\Wallet;

use App\Domain\StampCards\Models\StampCard;

/** Apple Wallet + Google Wallet: availability and refresh. Each side is off until the platform admin connects it. */
class WalletManager
{
    public function __construct(protected ApplePasses $apple, protected GoogleWallet $google) {}

    public function apple(): ApplePasses
    {
        return $this->apple;
    }

    public function google(): GoogleWallet
    {
        return $this->google;
    }

    public function refresh(StampCard $card): void
    {
        if ($this->apple->enabled()) {
            try {
                $this->apple->push($card);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        if ($this->google->enabled() && $card->google_object_id) {
            try {
                $this->google->update($card);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
