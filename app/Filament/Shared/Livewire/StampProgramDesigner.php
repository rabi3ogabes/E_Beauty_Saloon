<?php

namespace App\Filament\Shared\Livewire;

use App\Domain\Catalog\Models\Service;
use App\Domain\Catalog\Models\ServiceCategory;
use App\Domain\StampCards\Jobs\RefreshProgramWallets;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Support\CardDesign;
use App\Domain\StampCards\Support\CardPresenter;
use App\Domain\StampCards\Support\StampIcons;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The stamp card designer, shared by the salon dashboard and the platform admin (who edits on a salon's behalf).
 * Every request runs inside the salon's tenant context. The preview is the real card component, re-rendered live.
 */
class StampProgramDesigner extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $tenantId;

    #[Locked]
    public ?int $programId = null;

    /** URL to open after creating a programme; "{id}" is replaced. */
    #[Locked]
    public string $editUrl = '';

    #[Locked]
    public string $backUrl = '';

    public array $state = [];

    public array $design = [];

    public int $previewStamps = 6;

    public string $previewLocale = 'en';

    public string $tab = 'card';

    /** @var TemporaryUploadedFile|null */
    public $uploadImage = null;

    /** @var TemporaryUploadedFile|null */
    public $uploadEmpty = null;

    /** @var TemporaryUploadedFile|null */
    public $uploadLogo = null;

    public function mount(int $tenantId, ?int $programId = null, string $editUrl = '', string $backUrl = ''): void
    {
        $this->tenantId = $tenantId;
        $this->editUrl = $editUrl;
        $this->backUrl = $backUrl;
        $this->previewLocale = app()->getLocale() === 'ar' ? 'ar' : 'en';

        $this->inTenant(function () use ($programId) {
            $program = $programId ? StampProgram::findOrFail($programId) : null;
            $this->programId = $program?->id;
            $this->state = [
                'name_en' => $program?->getTranslation('name', 'en', false) ?? 'Signature card',
                'name_ar' => $program?->getTranslation('name', 'ar', false) ?? 'البطاقة المميزة',
                'reward_en' => $program?->getTranslation('reward', 'en', false) ?? 'A complimentary treatment',
                'reward_ar' => $program?->getTranslation('reward', 'ar', false) ?? 'جلسة مجانية',
                'terms_en' => $program?->getTranslation('terms', 'en', false) ?? '',
                'terms_ar' => $program?->getTranslation('terms', 'ar', false) ?? '',
                'stamps_required' => (int) ($program?->stamps_required ?? 10),
                'milestones' => collect((array) $program?->milestones)->map(fn ($m) => ['at' => (int) ($m['at'] ?? 0), 'en' => (string) data_get($m, 'label.en', ''), 'ar' => (string) data_get($m, 'label.ar', '')])->values()->all(),
                'earn_on' => $program?->earn_on ?? 'any_visit',
                'earn_mode' => $program?->earn_mode ?? 'per_visit',
                'service_ids' => array_map('intval', (array) $program?->service_ids),
                'category_ids' => array_map('intval', (array) $program?->category_ids),
                'min_spend' => $program ? rtrim(rtrim(number_format($program->min_spend / 100, 2, '.', ''), '0'), '.') : '0',
                'stamp_validity_days' => $program?->stamp_validity_days,
                'reward_validity_days' => $program?->reward_validity_days,
                'auto_issue' => (bool) ($program?->auto_issue ?? true),
                'is_active' => (bool) ($program?->is_active ?? true),
            ];
            $this->design = CardDesign::normalize($program ? (array) $program->design : array_merge(CardDesign::PRESETS['muse'], ['wordmark' => null]));
            $this->previewStamps = (int) min($this->state['stamps_required'], max(1, round($this->state['stamps_required'] * 0.6)));
        });
    }

    // ── Design helpers ─────────────────────────────────────────────────────

    public function applyPreset(string $key): void
    {
        abort_unless(isset(CardDesign::PRESETS[$key]), 422);
        $this->design = CardDesign::normalize(array_merge($this->design, CardDesign::PRESETS[$key], ['image' => null, 'empty_image' => null, 'empty_icon' => null]));
    }

    public function setDesign(string $key, mixed $value): void
    {
        abort_unless(array_key_exists($key, CardDesign::defaults()), 422);
        $this->design = CardDesign::normalize(array_merge($this->design, [$key => $value]));
    }

    public function clearImage(string $key): void
    {
        abort_unless(in_array($key, ['image', 'empty_image', 'logo'], true), 422);
        $this->design[$key] = null;
    }

    public function addMilestone(): void
    {
        $required = (int) $this->state['stamps_required'];
        if (count($this->state['milestones']) >= 4 || $required < 3) {
            return;
        }
        $taken = array_column($this->state['milestones'], 'at');
        $at = (int) round($required / 2);
        while (in_array($at, $taken, true) && $at < $required - 1) {
            $at++;
        }
        $this->state['milestones'][] = ['at' => $at, 'en' => '', 'ar' => ''];
    }

    public function removeMilestone(int $i): void
    {
        unset($this->state['milestones'][$i]);
        $this->state['milestones'] = array_values($this->state['milestones']);
    }

    public function updatedStateStampsRequired(): void
    {
        $this->state['stamps_required'] = max(StampProgram::MIN_STAMPS, min(StampProgram::MAX_STAMPS, (int) $this->state['stamps_required']));
        $this->previewStamps = min($this->previewStamps, $this->state['stamps_required']);
    }

    public function updatedUploadImage(): void
    {
        $this->design['image'] = $this->storeUpload('uploadImage');
    }

    public function updatedUploadEmpty(): void
    {
        $this->design['empty_image'] = $this->storeUpload('uploadEmpty');
        $this->design['empty_style'] = 'icon';
    }

    public function updatedUploadLogo(): void
    {
        $this->design['logo'] = $this->storeUpload('uploadLogo', 600);
    }

    /** Validate, shrink and store an uploaded image as PNG on the public disk. */
    protected function storeUpload(string $field, int $max = 512): ?string
    {
        $this->validate([$field => ['image', 'mimes:png,jpg,jpeg,webp', 'max:3072', 'dimensions:min_width=48,min_height=48,max_width=6000,max_height=6000']]);
        $file = $this->{$field};
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        $this->{$field} = null;
        if (! $src) {
            throw ValidationException::withMessages([$field => __('stamps.designer.bad_image')]);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $k = min(1, $max / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $src, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagepng($out, null, 7);
        $path = 'stamp-cards/'.$this->tenantId.'/'.Str::lower((string) Str::ulid()).'.png';
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    }

    // ── Save ───────────────────────────────────────────────────────────────

    public function save(): void
    {
        $this->authorizeEdit();
        $this->inTenant(function () {
            $data = $this->validate($this->rules(), [], $this->attributes());
            $s = $data['state'];
            if (! $this->programId && StampProgram::count() >= StampProgram::MAX_PER_SALON) {
                throw ValidationException::withMessages(['state.name_en' => __('stamps.designer.limit', ['max' => StampProgram::MAX_PER_SALON])]);
            }
            $required = (int) $s['stamps_required'];
            $milestones = collect($s['milestones'] ?? [])
                ->filter(fn ($m) => (int) $m['at'] >= 1 && (int) $m['at'] < $required && (filled($m['en']) || filled($m['ar'])))
                ->unique('at')->sortBy('at')
                ->map(fn ($m) => ['at' => (int) $m['at'], 'label' => ['en' => trim((string) ($m['en'] ?: $m['ar'])), 'ar' => trim((string) ($m['ar'] ?: $m['en']))]])
                ->values()->all();

            $program = $this->programId ? StampProgram::findOrFail($this->programId) : new StampProgram(['sort' => (int) StampProgram::max('sort') + 1]);
            $program->fill([
                'name' => ['en' => trim($s['name_en'] ?: $s['name_ar']), 'ar' => trim($s['name_ar'] ?: $s['name_en'])],
                'reward' => ['en' => trim($s['reward_en'] ?: $s['reward_ar']), 'ar' => trim($s['reward_ar'] ?: $s['reward_en'])],
                'terms' => ['en' => trim((string) $s['terms_en']), 'ar' => trim((string) $s['terms_ar'])],
                'stamps_required' => $required,
                'milestones' => $milestones,
                'earn_on' => $s['earn_on'],
                'earn_mode' => $s['earn_mode'],
                'service_ids' => $s['earn_on'] === 'services' ? array_values(array_map('intval', $s['service_ids'] ?? [])) : [],
                'category_ids' => $s['earn_on'] === 'categories' ? array_values(array_map('intval', $s['category_ids'] ?? [])) : [],
                'min_spend' => (int) round(((float) $s['min_spend']) * 100),
                'stamp_validity_days' => filled($s['stamp_validity_days']) ? (int) $s['stamp_validity_days'] : null,
                'reward_validity_days' => filled($s['reward_validity_days']) ? (int) $s['reward_validity_days'] : null,
                'auto_issue' => (bool) $s['auto_issue'],
                'is_active' => (bool) $s['is_active'],
                'design' => CardDesign::normalize($this->design),
            ])->save();
            $created = ! $this->programId;
            $this->programId = $program->id;
            if (! $created && $program->wasChanged()) {
                RefreshProgramWallets::dispatch($program->tenant_id, $program->id)->afterCommit();
            }
            activity()->performedOn($program)->causedBy(auth()->user())->log($created ? 'stamp_cards.program.created' : 'stamp_cards.program.updated');

            Notification::make()->success()->title(__('stamps.designer.saved'))->send();
            if ($created && $this->editUrl) {
                $this->redirect(str_replace('{id}', (string) $program->id, $this->editUrl), navigate: false);
            }
        });
    }

    protected function rules(): array
    {
        $services = $this->inTenant(fn () => Service::pluck('id')->all());
        $categories = $this->inTenant(fn () => ServiceCategory::pluck('id')->all());

        return [
            'state.name_en' => ['required_without:state.name_ar', 'nullable', 'string', 'max:60'],
            'state.name_ar' => ['required_without:state.name_en', 'nullable', 'string', 'max:60'],
            'state.reward_en' => ['required_without:state.reward_ar', 'nullable', 'string', 'max:80'],
            'state.reward_ar' => ['required_without:state.reward_en', 'nullable', 'string', 'max:80'],
            'state.terms_en' => ['nullable', 'string', 'max:500'],
            'state.terms_ar' => ['nullable', 'string', 'max:500'],
            'state.stamps_required' => ['required', 'integer', 'min:'.StampProgram::MIN_STAMPS, 'max:'.StampProgram::MAX_STAMPS],
            'state.milestones' => ['array', 'max:4'],
            'state.milestones.*.at' => ['integer', 'min:1', 'lt:state.stamps_required'],
            'state.milestones.*.en' => ['nullable', 'string', 'max:24'],
            'state.milestones.*.ar' => ['nullable', 'string', 'max:24'],
            'state.earn_on' => ['required', Rule::in(['any_visit', 'services', 'categories'])],
            'state.earn_mode' => ['required', Rule::in(['per_visit', 'per_service'])],
            'state.service_ids' => ['array', 'required_if:state.earn_on,services'],
            'state.service_ids.*' => ['integer', Rule::in($services)],
            'state.category_ids' => ['array', 'required_if:state.earn_on,categories'],
            'state.category_ids.*' => ['integer', Rule::in($categories)],
            'state.min_spend' => ['required', 'numeric', 'min:0', 'max:100000'],
            'state.stamp_validity_days' => ['nullable', 'integer', 'min:7', 'max:3650'],
            'state.reward_validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'state.auto_issue' => ['boolean'],
            'state.is_active' => ['boolean'],
        ];
    }

    protected function attributes(): array
    {
        return [
            'state.name_en' => __('stamps.designer.name'), 'state.name_ar' => __('stamps.designer.name'),
            'state.reward_en' => __('stamps.designer.reward'), 'state.reward_ar' => __('stamps.designer.reward'),
            'state.stamps_required' => __('stamps.designer.stamps_required'), 'state.service_ids' => __('stamps.designer.services'),
            'state.category_ids' => __('stamps.designer.categories'), 'state.min_spend' => __('stamps.designer.min_spend'),
            'state.milestones.*.at' => __('stamps.designer.milestone_at'),
        ];
    }

    // ── Render ─────────────────────────────────────────────────────────────

    public function render(): View
    {
        return $this->inTenant(function () {
            $tenant = tenant();
            $required = max(StampProgram::MIN_STAMPS, min(StampProgram::MAX_STAMPS, (int) ($this->state['stamps_required'] ?: 10)));
            $draft = new StampProgram([
                'name' => ['en' => $this->state['name_en'] ?: $this->state['name_ar'], 'ar' => $this->state['name_ar'] ?: $this->state['name_en']],
                'reward' => ['en' => $this->state['reward_en'] ?: $this->state['reward_ar'], 'ar' => $this->state['reward_ar'] ?: $this->state['reward_en']],
                'stamps_required' => $required,
                'milestones' => collect($this->state['milestones'])->map(fn ($m) => ['at' => (int) $m['at'], 'label' => ['en' => $m['en'] ?: $m['ar'], 'ar' => $m['ar'] ?: $m['en']]])->all(),
                'design' => $this->design,
            ]);
            $draft->setRelation('tenant', $tenant);
            $card = CardPresenter::make($draft, null, ['stamps' => min($this->previewStamps, $required)], $this->previewLocale);

            return view('filament.stamp-cards.designer', [
                'tenant' => $tenant,
                'preview' => Blade::render('<x-stamp-card :data="$data" />', ['data' => $card]),
                'icons' => StampIcons::all(),
                'presets' => CardDesign::PRESETS,
                'required' => $required,
                'services' => Service::query()->orderBy('name->'.app()->getLocale())->get()->mapWithKeys(fn ($s) => [$s->id => $s->getTranslation('name', app()->getLocale(), false) ?: $s->getTranslation('name', 'en', false)]),
                'categories' => ServiceCategory::query()->get()->mapWithKeys(fn ($c) => [$c->id => $c->getTranslation('name', app()->getLocale(), false) ?: $c->getTranslation('name', 'en', false)]),
                'salonLogo' => (bool) $tenant?->brand('logo_path'),
                'cardsIssued' => $this->programId ? StampProgram::find($this->programId)?->cards()->count() : 0,
            ]);
        });
    }

    protected function authorizeEdit(): void
    {
        $user = auth()->user();
        $ok = $user && ($user->is_platform
            ? $user->can('platform.tenants.manage')
            : (int) $user->tenant_id === $this->tenantId && ($user->can('marketing.manage') || $user->can('settings.manage')) && ! tenant()?->isReadOnly());
        abort_unless($ok, 403);
    }

    /** Run inside the salon's tenant context (the admin panel has none of its own). */
    protected function inTenant(callable $fn): mixed
    {
        $tenant = tenant()?->id === $this->tenantId ? tenant() : Tenant::findOrFail($this->tenantId);

        return app(TenantContext::class)->run($tenant, $fn);
    }
}
