<x-filament-panels::page>
    @if (! $this->record->hasModule('stamp_cards'))
        <div class="rounded-xl bg-warning-50 px-4 py-3 text-sm text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">{{ __('stamps.admin.module_off') }}</div>
    @endif
    @livewire(\App\Filament\Shared\Livewire\StampProgramDesigner::class, [
        'tenantId' => $this->record->id,
        'programId' => $this->program,
        'editUrl' => str_replace('__ID__', '{id}', $editUrl),
        'backUrl' => $backUrl,
    ], key('designer-'.$this->record->id.'-'.($this->program ?? 'new')))
</x-filament-panels::page>
