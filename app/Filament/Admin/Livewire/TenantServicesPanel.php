<?php

namespace App\Filament\Admin\Livewire;

use App\Domain\Billing\Actions\ChangeSubscription;
use App\Domain\Billing\Actions\MarkInvoicePaid;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Module;
use App\Domain\Billing\Models\Subscription;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Exceptions\DomainException;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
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

    /** ['key' => ..., 'action' => add|remove|pay] while the admin confirms. */
    public ?array $confirm = null;

    /** Manual payment form ("Add & mark as paid" / "Mark as paid"). */
    public bool $paying = false;

    public string $payMethod = 'bank_transfer';

    public string $payReference = '';

    public string $payNote = '';

    public const PAY_METHODS = ['bank_transfer', 'cash', 'card', 'cheque', 'other'];

    public function mount(int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function ask(string $key, string $action): void
    {
        abort_unless($this->canManage(), 403);
        abort_unless(in_array($action, ['add', 'remove', 'pay'], true) && Module::where('key', $key)->exists(), 422);
        $this->confirm = ['key' => $key, 'action' => $action];
        $this->paying = $action === 'pay';
        $this->reset('payReference', 'payNote');
        $this->payMethod = 'bank_transfer';
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->confirm = null;
        $this->paying = false;
    }

    public function startPaying(): void
    {
        abort_unless($this->canManage() && $this->confirm, 403);
        $this->paying = true;
    }

    /**
     * Add a service paid outside the platform (bank transfer, cash...): the prorated invoice is issued and settled at
     * once with a manual payment carrying the method, reference, note and the admin who recorded it.
     */
    public function addPaid(string $key): void
    {
        abort_unless($this->canManage(), 403);
        $data = $this->validatePayment();
        $sub = $this->subscription();
        abort_unless($sub && Module::where('key', $key)->where('is_active', true)->exists(), 422);
        if (in_array($key, (array) $sub->modules, true)) {
            $this->cancel();

            return;
        }
        try {
            $invoice = DB::transaction(function () use ($sub, $key, $data) {
                $invoice = app(ChangeSubscription::class)->handle($sub, $sub->plan, (int) $sub->branches_count, [...$this->extras($sub), $key]);
                $this->tag($invoice, $key);
                if ($invoice) {
                    $this->settle($invoice, $data, $key);
                }

                return $invoice;
            });
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        Feature::flushCache();
        activity()->performedOn($sub->tenant)->causedBy(auth()->user())
            ->withProperties(['module' => $key, 'invoice' => $invoice?->number, 'amount' => $invoice?->total, 'method' => $data['payMethod'], 'reference' => $data['payReference'] ?: null, 'note' => $data['payNote'] ?: null])
            ->log('tenant.module.added_paid');
        Notification::make()->success()->title(__('admin.services.added_paid', ['module' => __('salon.modules.'.$key)]))
            ->body($invoice ? __('admin.services.paid_body', ['number' => $invoice->number, 'amount' => money((int) $invoice->total, $invoice->currency)]) : null)->send();
        $this->cancel();
    }

    /** Settle the open invoice a pending service is waiting for. */
    public function markPaid(string $key): void
    {
        abort_unless($this->canManage(), 403);
        $data = $this->validatePayment();
        $sub = $this->subscription();
        $number = $sub ? ($this->pendingModules($sub)[$key] ?? null) : null;
        $invoice = $number ? Invoice::where('number', $number)->where('status', 'open')->first() : null;
        abort_unless($invoice && (int) $invoice->tenant_id === (int) $sub->tenant_id, 422);
        DB::transaction(fn () => $this->settle($invoice, $data, $key));
        Feature::flushCache();
        activity()->performedOn($sub->tenant)->causedBy(auth()->user())
            ->withProperties(['module' => $key, 'invoice' => $invoice->number, 'amount' => $invoice->total, 'method' => $data['payMethod'], 'reference' => $data['payReference'] ?: null, 'note' => $data['payNote'] ?: null])
            ->log('tenant.module.marked_paid');
        Notification::make()->success()->title(__('admin.services.added_paid', ['module' => __('salon.modules.'.$key)]))
            ->body(__('admin.services.paid_body', ['number' => $invoice->number, 'amount' => money((int) $invoice->total, $invoice->currency)]))->send();
        $this->cancel();
    }

    /** Remember which service an invoice was raised for (its change lists every module of the salon). */
    protected function tag(?Invoice $invoice, string $key): void
    {
        $item = $invoice?->items()->where('type', 'proration')->first();
        if ($item) {
            $item->forceFill(['meta' => array_merge((array) $item->meta, ['added_module' => $key])])->save();
        }
    }

    protected function settle(Invoice $invoice, array $data, string $key): void
    {
        $payment = app(MarkInvoicePaid::class)->handle($invoice, $data['payMethod'], $data['payReference'] ?: null, 'services-panel:'.$invoice->id, null, auth()->id());
        $payment->forceFill(['payload' => array_merge((array) $payment->payload, array_filter([
            'source' => 'admin_services_panel', 'module' => $key, 'note' => $data['payNote'] ?: null, 'recorded_by' => auth()->user()?->name,
        ]))])->save();
        if ($data['payNote']) {
            $invoice->forceFill(['notes' => trim(($invoice->fresh()->notes ? $invoice->fresh()->notes."\n" : '').$data['payNote'])])->save();
        }
    }

    protected function validatePayment(): array
    {
        return $this->validate([
            'payMethod' => ['required', 'in:'.implode(',', self::PAY_METHODS)],
            'payReference' => [$this->payMethod === 'cash' ? 'nullable' : 'required', 'string', 'max:100'],
            'payNote' => ['nullable', 'string', 'max:300'],
        ], [], [
            'payMethod' => __('admin.services.pay_method'), 'payReference' => __('admin.services.pay_reference'), 'payNote' => __('admin.services.pay_note'),
        ]);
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
                $this->tag($invoice, $key);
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
        $paid = $sub ? $this->paidRecords($sub) : [];

        $modules = Module::with('prices')->where('is_active', true)->orderBy('sort')->get()->map(function (Module $m) use ($sub, $included, $active, $free, $pending, $paid) {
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
                'paid' => $status === 'addon' ? ($paid[$m->key] ?? null) : null,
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
            'methods' => self::PAY_METHODS,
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

    /** The latest paid invoice that switched each add-on on: what was paid, how, when and who recorded it. */
    protected function paidRecords(Subscription $sub): array
    {
        $records = [];
        Invoice::query()->where('tenant_id', $sub->tenant_id)->where('type', 'proration')->where('status', 'paid')
            ->with(['items', 'payments' => fn ($q) => $q->where('status', 'succeeded')->latest('id')])->latest('id')->limit(50)->get()
            ->each(function (Invoice $invoice) use (&$records) {
                $payment = $invoice->payments->first();
                $key = data_get($invoice->items->firstWhere('type', 'proration')?->meta, 'added_module') ?? data_get($payment?->payload, 'module');
                if ($key) {
                    $records[$key] ??= [
                        'number' => $invoice->number,
                        'amount' => money((int) $invoice->total, $invoice->currency),
                        'method' => $payment?->gateway,
                        'reference' => $payment?->reference,
                        'note' => data_get($payment?->payload, 'note'),
                        'date' => ($payment?->paid_at ?? $invoice->paid_at)?->translatedFormat('j M Y'),
                        'by' => $payment?->approved_by ? User::find($payment->approved_by)?->name : null,
                        'url' => route('filament.admin.resources.invoices.view', ['record' => $invoice->id]),
                    ];
                }
            });

        return $records;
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
