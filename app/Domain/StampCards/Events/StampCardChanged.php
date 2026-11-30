<?php

namespace App\Domain\StampCards\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A card's stamps or rewards changed (dispatched after commit): wallets refresh. */
class StampCardChanged
{
    use Dispatchable;

    public function __construct(public int $cardId, public int $tenantId) {}
}
