<?php

namespace App\Filament\Admin\Livewire;

use App\Domain\Billing\Actions\ChangeSubscription;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Module;
use App\Domain\Billing\Models\Subscription;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Exceptions\DomainException;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Platform admin → salon side panel: every service (module) of one salon, with add (invoiced or complimentary),
 * remove, and a way into each service's settings. Billing goes through the same ChangeSubscription as plan changes.
 */
class TenantServicesPanel extends Component
{
    #[Locked]
    public int $tenantId;

    /** ['key' => ..., 'action' => add|remove] while the admin confirms. */
    public ?array $confirm = null;

    public function mount(int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function ask(string $key, string $action): void
    {
        abort_unless($this->canManage(), 403);
        abort_unless(in_array($action, ['add', 'remove'], true) && Module::where('key', $key)->exists(), 422);
        $this->confirm = ['key' => $key, 'action' => $action];
    }

    public function cancel(): void
    {
        $this->confirm = null;
    }

    /** Add a module: invoiced (prorated, applied when paid) or complimentary (applied now, never priced). */
    public function add(string $key, bool $complimentary = false): void
    {
        abort_unless($this->canManage(), 403);
        $sub = $this->subscription();
        abort_unless($sub && Module::where('key', $key)->where('is_active', true)->exists(), 422);
        if (in_array($key, (array) $sub->modules, true)) {
            $this->confirm = null;

            return;
        }

        if ($complimentary) {
            $snapshot = (array) $sub->price_snapshot;
            $snapshot['complimentary_modules'] = array_values(array_unique([...$sub->complimentaryModules(), $key]));
            $sub->update(['modules' => array_values(array_unique([...(array) $sub->modules, $key])), 'price_snapshot' => $snapshot]);
            Feature::flushCache();
            activity()->performedOn($sub->tenant)->causedBy(auth()->user())->withProperties(['module' => $key])->log('tenant.module.complimentary');
            Notification::make()->success()->title(__('admin.services.added_free', ['module' => __('salon.modules.'.$key)]))->send();
        } else {
            try {
                $invoice = app(ChangeSubscription::class)->handle($sub, $sub->plan, (int) $sub->branches_count, [...$this->extras($sub), $key]);
            } catch (DomainException $e) {
                Notification::make()->danger()->title($e->getMessage())->send();

                return;
            }
            activity()->performedOn($sub->tenant)->causedBy(auth()->user())->withProperties(['module' => $key, 'invoice' => $invoice?->number])->log('tenant.module.added');
            Notification::make()->success()
                ->title($invoice ? __('admin.services.added_invoiced', ['module' => __('salon.modules.'.$key), 'number' => $invoice->number]) : __('admin.services.added', ['module' => __('salon.modules.'.$key)]))
                ->send();
        }
        $this->confirm = null;
    }

    public function remove(string $key): void
    {
        abort_unless($this->canManage(), 403);
        $sub = $this->subscription();
        abort_unless($sub && in_array($key, (array) $sub->modules, true), 422);
        if (in_array($key, (array) ($sub->plan->included_modules ?? []), true)) {
            Notification::make()->warning()->title(__('admin.services.included_cannot_remove'))->send();

            return;
        }

        if (in_array($key, $sub->complimentaryModules(), true)) {
            $snapshot = (array) $sub->price_snapshot;
            $snapshot['complimentary_modules'] = array_values(array_diff($sub->complimentaryModules(), [$key]));
            $sub->update(['modules' => array_values(array_diff((array) $sub->modules, [$key])), 'price_snapshot' => $snapshot]);
            Feature::flushCache();
        } else {
            app(ChangeSubscription::class)->handle($sub, $sub->plan, (int) $sub->branches_count, array_values(array_diff($this->extras($sub), [$key])));
        }
        activity()->performedOn($sub->tenant)->causedBy(auth()->user())->withProperties(['module' => $key])->log('tenant.module.removed');
        Notification::make()->success()->title(__('admin.services.removed', ['module' => __('salon.modules.'.$key)]))->send();
        $this->confirm = null;
    }

    public function render(): View
    {
        $tenant = Tenant::with('currentSubscription.plan')->findOrFail($this->tenantId);
        $sub = $tenant->currentSubscription;
        $included = (array) ($sub?->plan?->included_modules ?? []);
        $active = (array) ($sub?->modules ?? []);
        $free = $sub?->complimentaryModules() ?? [];
        $pending = $sub ? $this->pendingModules($sub) : [];

        $modules = Module::with('prices')->where('is_active', true)->orderBy('sort')->get()->map(function (Module $m) use ($sub, $included, $active, $free, $pending) {
            $status = match (true) {
                in_array($m->key, $included, true) => 'included',
                in_array($m->key, $free, true) => 'complimentary',
                in_array($m->key, $active, true) => 'addon',
                isset($pending[$m->key]) => 'pending',
                default => 'off',
            };
            $price = $m->priceFor($sub?->plan);
            $monthly = $price ? (int) $price->price_per_month * ($price->per_branch ? max(1, (int) ($sub?->branches_count ?? 1)) : 1) : null;

            return [
                'key' => $m->key,
                'name' => $m->getTranslation('name', app()->getLocale(), false) ?: $m->getTranslation('name', 'en', false),
                'description' => $m->getTranslation('description', app()->getLocale(), false) ?: $m->getTranslation('description', 'en', false),
                'icon' => $m->icon ?: 'heroicon-o-squares-2x2',
                'status' => $status,
                'monthly' => $monthly,
                'perBranch' => (bool) $price?->per_branch,
                'invoice' => $pending[$m->key] ?? null,
            ];
        });

        $preview = null;
        if ($this->confirm && $sub && $this->confirm['action'] === 'add') {
            try {
                $preview = app(ChangeSubscription::class)->preview($sub, $sub->plan, (int) $sub->branches_count, [...$this->extras($sub), $this->confirm['key']])['prorated'];
            } catch (DomainException) {
                $preview = null;
            }
        }

        return view('filament.admin.tenant-services', [
            'tenant' => $tenant,
            'subscription' => $sub,
            'modules' => $modules,
            'preview' => $preview,
            'canManage' => $this->canManage(),
            'stamp' => $this->stampSummary($tenant),
        ]);
    }

    /** Modules waiting for an unpaid proration invoice: key => invoice number. */
    protected function pendingModules(Subscription $sub): array
    {
        $pending = [];
        Invoice::query()->where('subscription_id', $sub->id)->where('type', 'proration')->where('status', 'open')->with('items')->latest('id')->get()
            ->each(function (Invoice $invoice) use (&$pending, $sub) {
                foreach ((array) data_get($invoice->items->firstWhere('type', 'proration')?->meta, 'change.modules', []) as $key) {
                    if (! in_array($key, (array) $sub->modules, true)) {
                        $pending[$key] ??= $invoice->number;
                    }
                }
            });

        return $pending;
    }

    protected function stampSummary(Tenant $tenant): array
    {
        $programs = StampProgram::withoutGlobalScopes()->where('tenant_id', $tenant->id)->orderBy('sort')->get();

        return [
            'programs' => $programs->map(fn (StampProgram $p) => [
                'id' => $p->id,
                'name' => $p->getTranslation('name', app()->getLocale(), false) ?: $p->getTranslation('name', 'en', false),
                'active' => $p->is_active,
                'stamps' => $p->stamps_required,
                'cards' => $p->cards()->withoutGlobalScopes()->count(),
                'edit' => route('filament.admin.resources.tenants.stamp-cards', ['record' => $tenant->id, 'program' => $p->id]),
            ])->all(),
            'create' => route('filament.admin.resources.tenants.stamp-cards', ['record' => $tenant->id]),
        ];
    }

    protected function extras(Subscription $sub): array
    {
        return array_values(array_diff((array) $sub->modules, (array) ($sub->plan->included_modules ?? [])));
    }

    protected function subscription(): ?Subscription
    {
        return Tenant::with('currentSubscription.plan')->find($this->tenantId)?->currentSubscription;
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('platform.billing.manage');
    }
}
