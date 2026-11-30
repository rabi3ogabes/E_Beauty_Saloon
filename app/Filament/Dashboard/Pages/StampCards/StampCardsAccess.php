<?php

namespace App\Filament\Dashboard\Pages\StampCards;

/** Module + permission gates for the stamp card screens. */
final class StampCardsAccess
{
    public static function design(): bool
    {
        $user = auth()->user();

        return (bool) tenant()?->hasModule('stamp_cards') && ($user?->can('marketing.manage') || $user?->can('settings.manage'));
    }

    public static function desk(): bool
    {
        $user = auth()->user();

        return (bool) tenant()?->hasModule('stamp_cards') && ($user?->can('clients.manage') || $user?->can('pos.access') || $user?->can('marketing.manage'));
    }
}
