<x-filament-panels::page>
    @livewire(\App\Filament\Shared\Livewire\StampProgramDesigner::class, [
        'tenantId' => tenant()->id,
        'programId' => $this->program,
        'editUrl' => str_replace('__ID__', '{id}', \App\Filament\Dashboard\Pages\StampCards\StampCardDesigner::getUrl(['program' => '__ID__'])),
        'backUrl' => \App\Filament\Dashboard\Pages\StampCards\StampCards::getUrl(),
    ], key('designer-'.($this->program ?? 'new')))
</x-filament-panels::page>
