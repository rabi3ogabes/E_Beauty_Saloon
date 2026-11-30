<?php

namespace App\Filament\Dashboard\Pages\StampCards;

use App\Domain\StampCards\Models\StampProgram;
use Filament\Pages\Page;

/** The stamp card designer (new card or an existing one). */
class StampCardDesigner extends Page
{
    protected static ?string $slug = 'stamp-cards/design/{program?}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.stamp-cards.designer-page';

    public ?int $program = null;

    public static function canAccess(): bool
    {
        return StampCardsAccess::design();
    }

    public function mount(int|string|null $program = null): void
    {
        $this->program = $program ? StampProgram::findOrFail((int) $program)->id : null;
        abort_if(! $this->program && StampProgram::count() >= StampProgram::MAX_PER_SALON, 403);
    }

    public function getTitle(): string
    {
        return $this->program ? __('stamps.dashboard.edit_title') : __('stamps.dashboard.new_title');
    }

    public function getBreadcrumbs(): array
    {
        return [StampCards::getUrl() => __('stamps.dashboard.nav'), $this->getTitle()];
    }
}
