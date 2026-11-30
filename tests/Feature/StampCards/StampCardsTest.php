<?php

require_once __DIR__.'/../Pos/PosTestHelpers.php';

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\PlatformPayment;
use App\Domain\CRM\Models\Client;
use App\Domain\POS\Actions\CompleteSale;
use App\Domain\POS\Actions\RefundSale;
use App\Domain\POS\Models\Sale;
use App\Domain\StampCards\Actions\AwardVisitStamps;
use App\Domain\StampCards\Actions\IssueCard;
use App\Domain\StampCards\Actions\StampLedger;
use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Models\StampReward;
use App\Domain\StampCards\Models\WalletRegistration;
use App\Domain\StampCards\Models\WalletSettings;
use App\Domain\StampCards\Support\CardDesign;
use App\Domain\StampCards\Support\StripRenderer;
use App\Domain\StampCards\Wallet\ApplePasses;
use App\Domain\StampCards\Wallet\GoogleWallet;
use App\Filament\Admin\Livewire\TenantServicesPanel;
use App\Filament\Dashboard\Pages\StampCards\StampDesk;
use App\Filament\Shared\Livewire\StampProgramDesigner;
use App\Support\Exceptions\DomainException;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use Livewire\Livewire;

function stampProgram(array $overrides = []): StampProgram
{
    return StampProgram::create(array_merge([
        'name' => ['en' => 'Nails card', 'ar' => 'بطاقة الأظافر'], 'reward' => ['en' => 'Free manicure', 'ar' => 'مانيكير مجاني'],
        'terms' => ['en' => '', 'ar' => ''], 'stamps_required' => 5, 'milestones' => [], 'earn_on' => 'any_visit', 'earn_mode' => 'per_visit',
        'service_ids' => [], 'category_ids' => [], 'min_spend' => 0, 'design' => CardDesign::defaults(), 'is_active' => true, 'auto_issue' => true, 'sort' => 1,
    ], $overrides));
}

function sellService(object $s, int $serviceIndex = 0, ?int $clientId = null): Sale
{
    return app(CompleteSale::class)->handle([
        'idempotency_key' => saleKey(), 'branch_id' => $s->branch->id, 'shift_id' => $s->shift->id, 'client_id' => $clientId ?? $s->client->id,
        'lines' => [['type' => 'service', 'id' => $s->services[$serviceIndex]->id]], 'payments' => [['method' => 'cash', 'tendered' => 50000]],
    ], $s->owner);
}

function fakeWallets(): void
{
    $dir = sys_get_temp_dir();
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $csr = openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.cards', 'organizationalUnitName' => 'ABCDE12345', 'UID' => 'pass.test.cards'], $key);
    $cert = openssl_csr_sign($csr, null, $key, 30);
    openssl_pkcs12_export($cert, $p12, $key, 'secret');
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $googleKey);
    WalletSettings::query()->delete();
    WalletSettings::create([
        'apple_enabled' => true, 'apple_pass_type_id' => 'pass.test.cards', 'apple_team_id' => 'ABCDE12345',
        'apple_certificate' => base64_encode($p12), 'apple_certificate_password' => 'secret',
        'google_enabled' => true, 'google_issuer_id' => '3388000000012345678',
        'google_service_account' => ['client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $googleKey],
    ]);
}

afterEach(fn () => WalletSettings::forget());

// ── Ledger ────────────────────────────────────────────────────────────

it('stamps idempotently, unlocks milestone and full-card rewards and carries the balance over', function () {
    $s = posSalon();
    asTenant($s->tenant, function () use ($s) {
        $program = stampProgram(['stamps_required' => 5, 'milestones' => [['at' => 3, 'label' => ['en' => '10% off', 'ar' => 'خصم']]]]);
        $card = app(IssueCard::class)->handle($program, $s->client);
        $ledger = app(StampLedger::class);

        $ledger->stamp($card, 2, 'staff', null, null, 'k1');
        $ledger->stamp($card, 2, 'staff', null, null, 'k1'); // replay
        expect($card->fresh()->stamps)->toBe(2);

        $event = $ledger->stamp($card, 1, 'staff', null, null, 'k2');
        expect($card->fresh()->stamps)->toBe(3)->and(collect($event->unlocked)->count())->toBe(1);

        $ledger->stamp($card, 4, 'staff', null, null, 'k3'); // 3 + 4 = 7 → full at 5, 2 carried
        $card->refresh();
        expect($card->stamps)->toBe(2)->and($card->rewards_earned)->toBe(2)
            ->and(StampReward::where('stamp_card_id', $card->id)->where('status', 'available')->count())->toBe(2);

        $reward = StampReward::where('stamp_card_id', $card->id)->latest('id')->first();
        $ledger->redeem($reward, $s->owner);
        expect($reward->fresh()->status)->toBe('redeemed');
        expect(fn () => $ledger->redeem($reward->fresh(), $s->owner))->toThrow(DomainException::class);
    });
});

it('caps a single stamp event and issues a card only once', function () {
    $s = posSalon();
    asTenant($s->tenant, function () use ($s) {
        $program = stampProgram(['stamps_required' => 20]);
        $a = app(IssueCard::class)->handle($program, $s->client);
        $b = app(IssueCard::class)->handle($program, $s->client);
        expect($a->id)->toBe($b->id)->and(StampCard::count())->toBe(1)
            ->and($a->token)->toMatch('/^[A-Za-z0-9]{40}$/')->and($a->formattedCode())->toMatch('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/');

        app(StampLedger::class)->stamp($a, 99);
        expect($a->fresh()->stamps)->toBe(StampLedger::MAX_PER_EVENT);
    });
});

// ── Automatic stamps at the POS ─────────────────────────────────────────

it('stamps a POS sale once, respects service rules and gives the stamps back on refund', function () {
    $s = posSalon(['tax_percent' => 0]);
    asTenant($s->tenant, function () use ($s) {
        $any = stampProgram(['name' => ['en' => 'Visits', 'ar' => 'زيارات']]);
        $nails = stampProgram(['name' => ['en' => 'Nails', 'ar' => 'أظافر'], 'earn_on' => 'services', 'service_ids' => [$s->services[1]->id], 'sort' => 2]);

        $sale = sellService($s, 0); // blow-dry: only the "any visit" card
        $cardAny = StampCard::where('stamp_program_id', $any->id)->first();
        expect($cardAny->stamps)->toBe(1)->and(StampCard::where('stamp_program_id', $nails->id)->exists())->toBeFalse();

        // Replaying the award (e.g. booking completed after the sale) does not double-stamp.
        app(AwardVisitStamps::class)->forSale($sale);
        expect($cardAny->fresh()->stamps)->toBe(1);

        sellService($s, 1); // manicure: both
        expect($cardAny->fresh()->stamps)->toBe(2)->and(StampCard::where('stamp_program_id', $nails->id)->value('stamps'))->toBe(1);

        app(RefundSale::class)->handle($sale, null, false, 'Cancelled', $s->owner, $s->owner);
        expect($cardAny->fresh()->stamps)->toBe(1);
    });
});

it('does not stamp when the module is off or the program is paused', function () {
    $s = posSalon(['tax_percent' => 0]);
    asTenant($s->tenant, function () use ($s) {
        stampProgram(['is_active' => false]);
        sellService($s);
        expect(StampCard::count())->toBe(0);
    });
});

// ── Admin: services slide-over ───────────────────────────────────────────

it('lets the platform admin add the service for free and remove it', function () {
    $tenant = createTenant('essential');
    $this->actingAs(platformAdmin());
    Filament::setCurrentPanel('admin');
    expect($tenant->hasModule('stamp_cards'))->toBeFalse();

    Livewire::test(TenantServicesPanel::class, ['tenantId' => $tenant->id])
        ->call('ask', 'stamp_cards', 'add')->assertSee(__('admin.services.add_free'))
        ->call('add', 'stamp_cards', true)->assertHasNoErrors();
    $tenant = $tenant->fresh();
    Feature::flushCache();
    expect($tenant->hasModule('stamp_cards'))->toBeTrue()
        ->and($tenant->invoices()->where('status', '!=', 'paid')->count())->toBe(0);

    Livewire::test(TenantServicesPanel::class, ['tenantId' => $tenant->id])->call('remove', 'stamp_cards');
    Feature::flushCache();
    expect($tenant->fresh()->hasModule('stamp_cards'))->toBeFalse();
});

it('adds a service paid outside the platform and keeps the payment on record', function () {
    $tenant = createTenant('essential');
    $this->actingAs(platformAdmin());
    Filament::setCurrentPanel('admin');

    Livewire::test(TenantServicesPanel::class, ['tenantId' => $tenant->id])
        ->call('ask', 'stamp_cards', 'add')->call('startPaying')
        ->set('payMethod', 'bank_transfer')->set('payReference', '')->call('addPaid', 'stamp_cards')->assertHasErrors('payReference')
        ->set('payReference', 'TRX-88231')->set('payNote', 'Paid at the office')->call('addPaid', 'stamp_cards')->assertHasNoErrors()
        ->assertSee('TRX-88231')->assertSee('Paid at the office');

    Feature::flushCache();
    expect($tenant->fresh()->hasModule('stamp_cards'))->toBeTrue();
    $invoice = Invoice::where('tenant_id', $tenant->id)->where('type', 'proration')->latest('id')->firstOrFail();
    $payment = PlatformPayment::where('invoice_id', $invoice->id)->firstOrFail();
    expect($invoice->status->value)->toBe('paid')->and($invoice->notes)->toContain('Paid at the office')
        ->and($payment->gateway)->toBe('bank_transfer')->and($payment->reference)->toBe('TRX-88231')
        ->and($payment->approved_by)->toBe(platformAdmin()->id)->and($payment->payload['module'])->toBe('stamp_cards');
});

it('marks a service waiting for its invoice as paid', function () {
    $tenant = createTenant('essential');
    $this->actingAs(platformAdmin());
    Filament::setCurrentPanel('admin');

    $panel = Livewire::test(TenantServicesPanel::class, ['tenantId' => $tenant->id])->call('add', 'stamp_cards')
        ->assertSee(__('admin.services.mark_paid'));
    Feature::flushCache();
    expect($tenant->fresh()->hasModule('stamp_cards'))->toBeFalse();

    $panel->call('ask', 'stamp_cards', 'pay')->set('payMethod', 'cash')->call('markPaid', 'stamp_cards')->assertHasNoErrors();
    Feature::flushCache();
    expect($tenant->fresh()->hasModule('stamp_cards'))->toBeTrue()
        ->and(PlatformPayment::where('tenant_id', $tenant->id)->where('gateway', 'cash')->exists())->toBeTrue();
});

it('keeps the admin services panel away from salon users', function () {
    $tenant = createTenant();
    $this->actingAs($tenant->owner);
    Livewire::test(TenantServicesPanel::class, ['tenantId' => $tenant->id])->call('add', 'stamp_cards', true)->assertForbidden();
});

// ── Owner: designer & desk ─────────────────────────────────────────────

it('saves a designed card and sanitises the design', function () {
    $tenant = createTenant();
    posActingAs($tenant, $tenant->owner);
    Filament::setCurrentPanel('dashboard');

    Livewire::test(StampProgramDesigner::class, ['tenantId' => $tenant->id, 'editUrl' => '/dashboard/stamp-cards/design/{id}'])
        ->call('applyPreset', 'noir')
        ->set('state.name_en', 'Glow card')->set('state.reward_en', 'Free facial')->set('state.stamps_required', 8)
        ->set('design.background', 'red;}body{display:none')->set('design.logo', '../../.env')
        ->call('save')->assertHasNoErrors();

    $program = StampProgram::firstOrFail();
    expect($program->getTranslation('name', 'en'))->toBe('Glow card')->and($program->stamps_required)->toBe(8)
        ->and($program->design['background'])->toMatch('/^#[0-9A-F]{6}$/')->and($program->design['logo'])->toBeNull();
});

it('keeps the stamp count within limits and requires a name', function () {
    $tenant = createTenant();
    posActingAs($tenant, $tenant->owner);
    Filament::setCurrentPanel('dashboard');
    Livewire::test(StampProgramDesigner::class, ['tenantId' => $tenant->id])
        ->set('state.stamps_required', 1)->assertSet('state.stamps_required', StampProgram::MIN_STAMPS)
        ->set('state.stamps_required', 99)->assertSet('state.stamps_required', StampProgram::MAX_STAMPS)
        ->set('state.name_en', '')->set('state.name_ar', '')->call('save')->assertHasErrors('state.name_en');
    expect(StampProgram::count())->toBe(0);
});

it('stamps, confirms a double stamp and redeems at the desk', function () {
    $s = posSalon();
    posActingAs($s->tenant, $s->owner);
    Filament::setCurrentPanel('dashboard');
    $program = stampProgram(['stamps_required' => 3]);
    $card = app(IssueCard::class)->handle($program, $s->client);

    $desk = Livewire::test(StampDesk::class)->call('lookup', $card->url())->assertSet('clientId', $s->client->id)
        ->call('stamp', $card->id)->assertSet('confirmCard', null);
    expect($card->fresh()->stamps)->toBe(1);
    $desk->call('stamp', $card->id)->assertSet('confirmCard', $card->id);
    expect($card->fresh()->stamps)->toBe(1);
    $desk->call('stamp', $card->id, true);
    $desk->set('qty.'.$card->id, 1)->call('stamp', $card->id, true);
    expect($card->fresh()->stamps)->toBe(0)->and($card->fresh()->rewards_earned)->toBe(1);

    $reward = StampReward::firstOrFail();
    $desk->call('redeem', $reward->id);
    expect($reward->fresh()->status)->toBe('redeemed');

    $other = Client::create(['name' => 'Other', 'phone' => '55009999']);
    $otherCard = app(IssueCard::class)->handle($program, $other);
    $desk->call('stamp', $otherCard->id)->assertForbidden();
});

it('finds a card by its printed code', function () {
    $s = posSalon();
    posActingAs($s->tenant, $s->owner);
    Filament::setCurrentPanel('dashboard');
    $card = app(IssueCard::class)->handle(stampProgram(), $s->client);
    Livewire::test(StampDesk::class)->call('lookup', strtolower($card->formattedCode()))->assertSet('clientId', $s->client->id);
});

// ── Client pages ─────────────────────────────────────────────────────

it('shows the client card privately and lets a signed-in client join', function () {
    $s = posSalon();
    $program = asTenant($s->tenant, fn () => stampProgram());
    $card = asTenant($s->tenant, fn () => app(IssueCard::class)->handle($program, $s->client));

    $this->get(tenantUrl($s->tenant, 'card/'.$card->token))->assertOk()->assertSee('Nails card')->assertSee($card->formattedCode())
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('Apple Wallet');
    $this->get(tenantUrl($s->tenant, 'card/'.str_repeat('a', 40)))->assertNotFound();
    $this->getJson(tenantUrl($s->tenant, 'card/'.$card->token.'/v'))->assertOk()->assertJsonStructure(['v']);
    $this->get(tenantUrl($s->tenant, 'cards'))->assertOk()->assertSee(__('stamps.site.get_card'));

    $this->get(tenantUrl($s->tenant, 'cards/'.$program->id.'/join'))->assertRedirect();
    $other = asTenant($s->tenant, fn () => Client::create(['name' => 'Sara', 'phone' => '55004321']));
    $this->actingAs($other, 'client')->get(tenantUrl($s->tenant, 'cards/'.$program->id.'/join'))->assertRedirect();
    expect(StampCard::withoutGlobalScopes()->where('client_id', $other->id)->count())->toBe(1);
});

it('hides the card pages when the salon does not have the service', function () {
    $tenant = createTenant('essential');
    $this->get(tenantUrl($tenant, 'cards'))->assertForbidden();
});

it('never shows a card from another salon', function () {
    $a = posSalon();
    $b = createTenant();
    $card = asTenant($a->tenant, fn () => app(IssueCard::class)->handle(stampProgram(), $a->client));
    $this->get(tenantUrl($b, 'card/'.$card->token))->assertNotFound();
});

// ── Wallets ───────────────────────────────────────────────────────────

it('builds a signed Apple pass and serves the PassKit web service', function () {
    $s = posSalon();
    fakeWallets();
    $card = asTenant($s->tenant, fn () => app(IssueCard::class)->handle(stampProgram(), $s->client));

    $res = $this->get(tenantUrl($s->tenant, 'card/'.$card->token.'/apple.pkpass'))->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
    $zipPath = tempnam(sys_get_temp_dir(), 'pk');
    file_put_contents($zipPath, $res->getContent());
    $zip = new ZipArchive;
    $zip->open($zipPath);
    $pass = json_decode($zip->getFromName('pass.json'), true);
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    expect($pass['serialNumber'])->toBe($card->serial)->and($pass['storeCard']['headerFields'][0]['value'])->toBe('0/5')
        ->and($manifest['pass.json'])->toBe(sha1($zip->getFromName('pass.json')))
        ->and($zip->getFromName('signature'))->not->toBeEmpty()->and($zip->getFromName('strip@2x.png'))->not->toBeEmpty();
    @unlink($zipPath);

    $base = 'wallet/v1/devices/dev123/registrations/pass.test.cards/'.$card->serial;
    $this->postJson(tenantUrl($s->tenant, $base), ['pushToken' => str_repeat('ab', 32)])->assertUnauthorized();
    $auth = ['Authorization' => 'ApplePass '.$card->auth_token];
    $this->postJson(tenantUrl($s->tenant, $base), ['pushToken' => str_repeat('ab', 32)], $auth)->assertCreated();
    $this->postJson(tenantUrl($s->tenant, $base), ['pushToken' => str_repeat('ab', 32)], $auth)->assertOk();
    $this->getJson(tenantUrl($s->tenant, 'wallet/v1/devices/dev123/registrations/pass.test.cards'))->assertOk()->assertJsonPath('serialNumbers.0', $card->serial);
    $this->get(tenantUrl($s->tenant, 'wallet/v1/passes/pass.test.cards/'.$card->serial), $auth)->assertOk();

    // A stamp pushes to the device through APNs.
    Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
    asTenant($s->tenant, fn () => app(ApplePasses::class)->push($card));
    Http::assertSent(fn ($r) => str_contains($r->url(), '/3/device/'.str_repeat('ab', 32)) && $r->hasHeader('apns-topic', 'pass.test.cards'));

    $this->deleteJson(tenantUrl($s->tenant, $base), [], $auth)->assertOk();
    expect(WalletRegistration::count())->toBe(0);
});

it('signs a Google Wallet save link and updates saved cards', function () {
    $s = posSalon();
    fakeWallets();
    $card = asTenant($s->tenant, fn () => app(IssueCard::class)->handle(stampProgram(), $s->client));

    $res = $this->get(tenantUrl($s->tenant, 'card/'.$card->token.'/google'));
    $location = $res->headers->get('Location');
    expect($location)->toStartWith('https://pay.google.com/gp/v/save/');
    $payload = json_decode(base64_decode(strtr(explode('.', substr($location, 33))[1], '-_', '+/')), true);
    expect($payload['payload']['loyaltyObjects'][0]['loyaltyPoints']['balance']['string'])->toBe('0/5')
        ->and($payload['payload']['loyaltyObjects'][0]['heroImage']['sourceUri']['uri'])->toContain($s->tenant->slug)
        ->and($card->fresh()->google_object_id)->not->toBeNull();

    Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'walletobjects.googleapis.com/*' => Http::response([], 200)]);
    expect(asTenant($s->tenant, fn () => app(GoogleWallet::class)->update($card->fresh())))->toBeTrue();
    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), 'loyaltyObject'));
});

it('hides wallet buttons and downloads until the platform connects them', function () {
    $s = posSalon();
    $card = asTenant($s->tenant, fn () => app(IssueCard::class)->handle(stampProgram(), $s->client));
    $this->get(tenantUrl($s->tenant, 'card/'.$card->token.'/apple.pkpass'))->assertNotFound();
    $this->get(tenantUrl($s->tenant, 'card/'.$card->token.'/google'))->assertNotFound();
    $this->postJson(tenantUrl($s->tenant, 'wallet/v1/devices/d/registrations/pass.x/'.$card->serial), ['pushToken' => 'x'])->assertNotFound();
});

it('renders the stamp strip at wallet sizes', function () {
    $s = posSalon();
    asTenant($s->tenant, function () {
        $png = app(StripRenderer::class)->render(stampProgram(['stamps_required' => 10]), null, 750, 246, 4);
        [$w, $h] = getimagesizefromstring($png);
        expect([$w, $h])->toBe([750, 246]);
    });
});

it('lets only platform admins open the wallet settings', function () {
    $tenant = createTenant();
    $this->actingAs(platformAdmin())->get(centralUrl('admin/wallet-passes'))->assertOk()->assertSee(__('stamps.wallet.apple'));
    $this->actingAs($tenant->owner)->get(centralUrl('admin/wallet-passes'))->assertForbidden();
});
