<?php

namespace App\Filament\Dashboard\Pages\StampCards;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampEvent;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Models\StampReward;
use App\Domain\StampCards\Support\CardPresenter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Blade;

/** Stamp cards overview: the salon's cards, how they perform, and what happened lately. */
class StampCards extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 45;

    protected static ?string $slug = 'stamp-cards';

    protected string $view = 'filament.stamp-cards.index';

    public static function canAccess(): bool
    {
        return StampCardsAccess::design();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('salon.nav.clients');
    }

    public static function getNavigationLabel(): string
    {
        return __('stamps.dashboard.nav');
    }

    public function getTitle(): string
    {
        return __('stamps.dashboard.title');
    }

    public function getSubheading(): ?string
    {
        return __('stamps.dashboard.subtitle');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('desk')->label(__('stamps.desk.nav'))->icon(Heroicon::OutlinedQrCode)->color('gray')->url(StampDesk::getUrl())->visible(StampDesk::canAccess()),
            Action::make('new')->label(__('stamps.dashboard.new'))->icon(Heroicon::OutlinedPlus)->url(StampCardDesigner::getUrl())
                ->visible(StampProgram::count() < StampProgram::MAX_PER_SALON),
        ];
    }

    public function toggle(int $id): void
    {
        abort_unless(StampCardsAccess::design() && ! tenant()?->isReadOnly(), 403);
        $program = StampProgram::findOrFail($id);
        $program->update(['is_active' => ! $program->is_active]);
        Notification::make()->success()->title($program->is_active ? __('stamps.dashboard.resumed') : __('stamps.dashboard.paused'))->send();
    }

    protected function getViewData(): array
    {
        $month = now()->startOfMonth();
        $programs = StampProgram::query()->withCount('cards')->orderBy('sort')->get();

        return [
            'programs' => $programs->map(fn (StampProgram $p) => [
                'model' => $p,
                'card' => Blade::render('<x-stamp-card :data="$data" size="sm" />', ['data' => CardPresenter::make($p, null, ['stamps' => (int) round($p->stamps_required * 0.6)])]),
                'edit' => StampCardDesigner::getUrl(['program' => $p->id]),
                'join' => tenant()->url('/cards'),
            ]),
            'kpis' => [
                'cards' => StampCard::count(),
                'stamps' => (int) StampEvent::where('type', 'stamp')->where('created_at', '>=', $month)->sum('qty'),
                'unlocked' => StampReward::where('created_at', '>=', $month)->count(),
                'redeemed' => StampReward::where('status', 'redeemed')->where('redeemed_at', '>=', $month)->count(),
            ],
            'recent' => StampEvent::query()->with(['card.client', 'card.program', 'user'])->whereIn('type', ['stamp', 'redeem', 'reward', 'adjust', 'reversal', 'issue'])
                ->latest('id')->limit(12)->get(),
        ];
    }
}
