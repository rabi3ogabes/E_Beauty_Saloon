<?php

use App\Domain\StampCards\Actions\ExpireStampCards;
use Illuminate\Support\Facades\Schedule;

// Lapse stamps after a programme's inactivity window and close expired rewards (idempotent).
Schedule::call(fn () => app(ExpireStampCards::class)->handle())->dailyAt('03:40')->name('stamp-cards:expire')->withoutOverlapping();
