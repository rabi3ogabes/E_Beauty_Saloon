<?php

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Domain\StampCards\Models\StampProgram;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Platform admin designs a salon's stamp cards (same designer the salon owner uses). */
class ManageStampCards extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TenantResource::class;

    protected string $view = 'filament.admin.manage-stamp-cards';

    public ?int $program = null;

    public function mount(int|string $record, int|string|null $program = null): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(auth()->user()?->can('platform.tenants.manage'), 403);
        $this->program = $program ? (int) $program : null;
        if ($this->program) {
            abort_unless(StampProgram::withoutGlobalScopes()->where('tenant_id', $this->record->id)->whereKey($this->program)->exists(), 404);
        }
    }

    public function getTitle(): string|Htmlable
    {
        return __('stamps.admin.title', ['salon' => $this->record->name]);
    }

    public function getBreadcrumbs(): array
    {
        return [
            TenantResource::getUrl() => __('admin.tenant.plural'),
            TenantResource::getUrl('view', ['record' => $this->record]) => $this->record->name,
            __('salon.modules.stamp_cards'),
        ];
    }

    protected function getHeaderActions(): array
    {
        $programs = StampProgram::withoutGlobalScopes()->where('tenant_id', $this->record->id)->orderBy('sort')->get();

        return [
            Action::make('new')->label(__('stamps.admin.new'))->icon(Heroicon::OutlinedPlus)->color('gray')
                ->visible($this->program !== null)
                ->url(TenantResource::getUrl('stamp-cards', ['record' => $this->record])),
            ...$programs->map(fn (StampProgram $p) => Action::make('program'.$p->id)
                ->label($p->getTranslation('name', app()->getLocale(), false) ?: $p->getTranslation('name', 'en', false))
                ->color($p->id === $this->program ? 'primary' : 'gray')->outlined($p->id !== $this->program)
                ->url(TenantResource::getUrl('stamp-cards', ['record' => $this->record, 'program' => $p->id])))->all(),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'editUrl' => TenantResource::getUrl('stamp-cards', ['record' => $this->record, 'program' => '__ID__']),
            'backUrl' => TenantResource::getUrl(),
        ];
    }
}
