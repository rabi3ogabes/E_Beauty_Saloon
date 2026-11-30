<?php

namespace App\Domain\StampCards\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A card unlocked a reward (dispatched after commit): the client is told. */
class StampRewardUnlocked
{
    use Dispatchable;

    public function __construct(public int $rewardId, public int $tenantId) {}
}
