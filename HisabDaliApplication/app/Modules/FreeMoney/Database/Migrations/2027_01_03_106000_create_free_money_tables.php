<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47.03 Marketplaces and online wallets of a freelancer (batch 29).
 *
 *  free_wallets       Upwork, Fiverr, Payoneer, Wise or a bank abroad: a
 *                     name, a kind and one currency, nothing to sign in with;
 *  free_wallet_moves  what came in and went out, in the wallet's own money
 *                     and in taka as booked on 1190; each belongs to a
 *                     voucher and counts until that is taken back;
 *  free_withdrawals   money that left a wallet for an account of the
 *                     business or another wallet: on the way, or arrived
 *                     (then with its voucher), with the bank's paper;
 *  free_rates         rates the person wrote down, never fetched.
 *
 * A balance is never stored. Money is in whole minor units (cents) and
 * whole paisa. Written only by App\Modules\FreeMoney\Support.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('free_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('kind', 12)->default('marketplace');
            $table->char('currency', 3);
            // What the marketplace usually keeps, in hundredths of a percent; typed by the person, only proposed.
            $table->unsignedSmallInteger('usual_fee_bp')->nullable();
            $table->string('note', 200)->nullable();
            $table->boolean('active')->default(true);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
        });

        Schema::create('free_wallet_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('wallet_id')->constrained('free_wallets')->restrictOnDelete();
            $table->date('on_day');
            $table->bigInteger('minor');
            $table->bigInteger('paisa');
            // opening, receipt, refund, withdraw, transfer, fee, bought, correction
            $table->string('kind', 12);
            $table->foreignUuid('voucher_id')->constrained('vouchers')->restrictOnDelete();
            // The operation of a project (free_projects.id).
            $table->foreignUuid('project_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->string('words', 200)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->unique(['voucher_id', 'wallet_id']);
            $table->index(['wallet_id', 'on_day']);
            $table->index('business_id');
        });

        Schema::create('free_withdrawals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('wallet_id')->constrained('free_wallets')->restrictOnDelete();
            // Where it goes: an account of the business, or another wallet.
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('to_wallet_id')->nullable()->constrained('free_wallets')->restrictOnDelete();
            $table->string('state', 10)->default('way'); // way, arrived, cancelled
            // All that left the wallet, and what of it was a fee in the wallet's money.
            $table->bigInteger('minor');
            $table->bigInteger('fee_minor')->default(0);
            $table->date('left_on');
            $table->date('came_on')->nullable();
            // In taka: what arrived, a fee taken on the way, tax the bank took, and what the wallet's money stood at in the books.
            $table->bigInteger('got_paisa')->nullable();
            $table->bigInteger('fee_paisa')->default(0);
            $table->bigInteger('tax_paisa')->default(0);
            $table->bigInteger('booked_paisa')->nullable();
            $table->string('reference', 80)->nullable();
            $table->string('certificate_no', 80)->nullable();
            $table->date('paper_on')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['wallet_id', 'state']);
            $table->index(['business_id', 'came_on']);
        });

        Schema::create('free_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->date('on_day');
            $table->decimal('rate', 12, 4);
            $table->string('source', 100)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'currency', 'on_day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX free_wallets_name ON free_wallets (business_id, lower(name), currency)');
            DB::statement("ALTER TABLE free_wallets ADD CONSTRAINT free_wallets_check CHECK (kind IN ('marketplace', 'payment', 'bank_abroad') AND (usual_fee_bp IS NULL OR usual_fee_bp <= 10000))");
            DB::statement('ALTER TABLE free_wallet_moves ADD CONSTRAINT free_wallet_moves_check CHECK ((minor > 0 AND paisa > 0) OR (minor < 0 AND paisa < 0))');
            DB::statement("ALTER TABLE free_withdrawals ADD CONSTRAINT free_withdrawals_check CHECK (state IN ('way', 'arrived', 'cancelled') AND minor > 0 AND fee_minor >= 0 AND fee_minor < minor AND fee_paisa >= 0 AND tax_paisa >= 0 AND (account_id IS NULL) <> (to_wallet_id IS NULL) AND (state <> 'arrived' OR (voucher_id IS NOT NULL AND came_on IS NOT NULL)))");
            DB::statement('ALTER TABLE free_rates ADD CONSTRAINT free_rates_check CHECK (rate > 0)');
        }
    }

    public function down(): void
    {
        foreach (['free_rates', 'free_withdrawals', 'free_wallet_moves', 'free_wallets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
