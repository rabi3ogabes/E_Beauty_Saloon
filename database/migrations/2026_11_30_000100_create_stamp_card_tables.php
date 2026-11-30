<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A failed earlier run (MySQL DDL is not transactional) may have left empty tables behind: this migration was
        // never recorded, so anything here is from that attempt and safe to drop.
        Schema::disableForeignKeyConstraints();
        foreach (['wallet_settings', 'wallet_registrations', 'stamp_rewards', 'stamp_events', 'stamp_cards', 'stamp_programs'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::enableForeignKeyConstraints();

        // A salon's stamp card programme ("Nails card: 10 stamps = free manicure"). Design + rules as JSON.
        Schema::create('stamp_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->json('name');
            $table->json('reward');                       // final reward text {"en","ar"}
            $table->unsignedTinyInteger('stamps_required')->default(10);
            $table->json('milestones')->nullable();      // [{"at":5,"label":{"en":"50% off","ar":"..."}}] rewards before the last stamp
            $table->string('earn_on', 20)->default('any_visit'); // any_visit|services|categories
            $table->string('earn_mode', 20)->default('per_visit'); // per_visit|per_service
            $table->json('service_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->unsignedBigInteger('min_spend')->default(0); // minor units
            $table->unsignedSmallInteger('stamp_validity_days')->nullable(); // stamps lapse after N days without a visit
            $table->unsignedSmallInteger('reward_validity_days')->nullable(); // an earned reward must be used within N days
            $table->json('design');                       // layout, icon, colours, labels — see StampCards\Support\CardDesign
            $table->json('terms')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_issue')->default(true); // give every client a card on their first qualifying visit
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // One client's card in a programme.
        Schema::create('stamp_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('stamp_program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->uuid('serial')->unique();             // Apple Wallet serial / Google object suffix
            $table->string('token', 64)->unique();        // public card link /card/{token}
            $table->string('code', 12)->index();          // short code printed under the QR (manual entry at the desk)
            $table->string('auth_token', 64);             // Apple Wallet web service secret
            $table->unsignedSmallInteger('stamps')->default(0);
            $table->unsignedInteger('lifetime_stamps')->default(0);
            $table->unsignedInteger('rewards_earned')->default(0);
            $table->unsignedInteger('rewards_redeemed')->default(0);
            $table->timestamp('last_stamp_at')->nullable();
            $table->timestamp('wallet_added_at')->nullable();
            $table->string('google_object_id')->nullable();
            $table->unsignedInteger('version')->default(1); // bumped on every change (wallet "last updated")
            $table->timestamps();
            $table->unique(['stamp_program_id', 'client_id']);
        });

        // Append-only history. The idempotency key makes a visit stamp exactly once per card.
        Schema::create('stamp_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('stamp_card_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                   // stamp|reversal|adjust|reward|redeem|expire|issue
            $table->smallInteger('qty')->default(0);
            $table->string('source', 20)->default('staff'); // pos|booking|staff|scan|system|admin
            $table->nullableMorphs('reference');          // Sale, Booking, StampReward
            $table->foreignId('user_id')->nullable();     // staff member
            $table->foreignId('branch_id')->nullable();
            $table->string('note', 190)->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->unsignedSmallInteger('balance_after')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('stamp_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('stamp_card_id')->constrained()->cascadeOnDelete();
            $table->json('label');
            $table->string('status', 20)->default('available'); // available|redeemed|expired|void
            $table->unsignedSmallInteger('at_stamp')->nullable(); // milestone position, null = the full card
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->foreignId('redeemed_by')->nullable();
            $table->foreignId('redeemed_branch_id')->nullable();
            $table->nullableMorphs('redeemed_on');        // the Sale it was used on
            $table->timestamps();
            $table->index(['stamp_card_id', 'status']);
        });

        // Apple Wallet devices that installed a card (PassKit web service), so updates can be pushed.
        Schema::create('wallet_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('device_library_id', 128);
            $table->string('push_token', 255);
            $table->string('pass_type_id', 128);
            $table->string('serial', 64)->index();
            $table->timestamps();
            $table->unique(['device_library_id', 'pass_type_id', 'serial'], 'wallet_reg_device_pass_serial_unique'); // MySQL: names ≤ 64 chars
        });

        // Platform-wide wallet credentials (one row), secrets encrypted by the model casts.
        Schema::create('wallet_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('apple_enabled')->default(false);
            $table->string('apple_pass_type_id', 128)->nullable();
            $table->string('apple_team_id', 16)->nullable();
            $table->text('apple_certificate')->nullable();
            $table->text('apple_certificate_password')->nullable();
            $table->text('apple_wwdr')->nullable();
            $table->timestamp('apple_certificate_expires_at')->nullable();
            $table->boolean('google_enabled')->default(false);
            $table->string('google_issuer_id', 32)->nullable();
            $table->text('google_service_account')->nullable();
            $table->string('google_client_email')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        // Platform catalogue: the new module (existing installs; fresh installs get it from the seeder).
        if (Schema::hasTable('modules') && DB::table('modules')->where('key', 'loyalty')->exists() && ! DB::table('modules')->where('key', 'stamp_cards')->exists()) {
            $id = DB::table('modules')->insertGetId([
                'key' => 'stamp_cards',
                'name' => json_encode(['en' => 'Digital stamp cards', 'ar' => 'بطاقات الأختام الرقمية'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode(['en' => 'Branded loyalty cards in Apple & Google Wallet: a stamp every visit, a reward that brings clients back.', 'ar' => 'بطاقات ولاء بهوية الصالون في محفظة آبل وجوجل: ختم مع كل زيارة ومكافأة تعيد العميلات.'], JSON_UNESCAPED_UNICODE),
                'icon' => 'heroicon-o-ticket',
                'pricing_mode' => 'per_account',
                'sort' => (int) DB::table('modules')->max('sort') + 1,
                'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (Schema::hasTable('module_prices')) {
                DB::table('module_prices')->insert(['module_id' => $id, 'plan_id' => null, 'price_per_month' => 4900, 'per_branch' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('modules')) {
            $id = DB::table('modules')->where('key', 'stamp_cards')->value('id');
            if ($id) {
                DB::table('module_prices')->where('module_id', $id)->delete();
                DB::table('modules')->whereKey($id)->delete();
            }
        }
        foreach (['wallet_settings', 'wallet_registrations', 'stamp_rewards', 'stamp_events', 'stamp_cards', 'stamp_programs'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
