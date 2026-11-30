<?php

namespace App\Domain\StampCards\Models;

use Illuminate\Database\Eloquent\Model;

/** An Apple Wallet device that installed a card (PassKit web service). Not tenant-scoped: Apple calls without a salon. */
class WalletRegistration extends Model
{
    protected $guarded = ['id'];
}
