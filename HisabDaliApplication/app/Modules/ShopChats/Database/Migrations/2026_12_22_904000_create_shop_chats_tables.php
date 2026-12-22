<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M20.04 Buyer and seller write to each other. shop_chats is one talk: one
 * per buyer, business and thing it is about (a product, an order, the shop
 * itself). shop_chat_messages is what they wrote, only added to;
 * shop_chat_photos are private files. shop_chat_blocks says who may not
 * write to whom, shop_chat_reports what one side told HisabDali: without a
 * report, a complaint or a dispute no admin reads a talk. Added by hand
 * (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_chats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // The buyer; a visitor signs in first.
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->foreignUuid('online_listing_id')->nullable()->constrained('online_listings')->nullOnDelete();
            $table->foreignUuid('seller_order_id')->nullable()->constrained('seller_orders')->nullOnDelete();
            // The product's name, the order's number or the shop's name when it began.
            $table->string('subject', 200);
            $table->unsignedInteger('last_no')->default(0);
            $table->string('last_side', 10)->nullable();
            $table->timestamp('last_at');
            // Messages of the other side not looked at yet.
            $table->unsignedInteger('buyer_unread')->default(0);
            $table->unsignedInteger('seller_unread')->default(0);
            // The buyer's account was deleted: it goes as soon as nothing keeps it.
            $table->timestamp('delete_after')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'last_at']);
            $table->index(['user_id', 'last_at']);
            $table->index('last_at');
            $table->index('seller_order_id');
        });

        Schema::create('shop_chat_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_chat_id')->constrained('shop_chats')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedInteger('message_no');
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            // It holds a number, an address or a link and there was no order yet: the reader is warned.
            $table->boolean('contact')->default(false);
            $table->timestamp('created_at');

            $table->unique(['shop_chat_id', 'message_no']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('shop_chat_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_chat_id')->constrained('shop_chats')->cascadeOnDelete();
            $table->foreignUuid('shop_chat_message_id')->constrained('shop_chat_messages')->cascadeOnDelete();
            $table->string('path', 200);
            $table->timestamp('created_at');

            $table->index('shop_chat_message_id');
        });

        Schema::create('shop_chat_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Buyer or seller blocked the other one (both ids). HisabDali may also stop one of them everywhere: then the other id is empty.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('by_side', 10);
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index('business_id');
            $table->index('user_id');
        });

        Schema::create('shop_chat_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_chat_id')->constrained('shop_chats')->cascadeOnDelete();
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->string('state', 10)->default('open');
            $table->string('result', 20)->nullable();
            $table->string('answer', 500)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE shop_chats ADD CONSTRAINT shop_chats_kind_check CHECK (kind IN ('listing', 'order', 'shop'))");
            DB::statement("ALTER TABLE shop_chat_messages ADD CONSTRAINT shop_chat_messages_side_check CHECK (side IN ('buyer', 'seller'))");
            DB::statement("ALTER TABLE shop_chat_blocks ADD CONSTRAINT shop_chat_blocks_side_check CHECK (by_side IN ('buyer', 'seller', 'support') AND (business_id IS NOT NULL OR user_id IS NOT NULL) AND (by_side = 'support' OR (business_id IS NOT NULL AND user_id IS NOT NULL)))");
            DB::statement("ALTER TABLE shop_chat_reports ADD CONSTRAINT shop_chat_reports_state_check CHECK (side IN ('buyer', 'seller') AND state IN ('open', 'closed') AND (state = 'open') = (closed_at IS NULL))");
            // One talk per buyer, business and thing, also when the first message is sent twice at once.
            DB::statement("CREATE UNIQUE INDEX shop_chats_listing_unique ON shop_chats (user_id, online_listing_id) WHERE kind = 'listing' AND online_listing_id IS NOT NULL");
            DB::statement("CREATE UNIQUE INDEX shop_chats_order_unique ON shop_chats (user_id, seller_order_id) WHERE kind = 'order' AND seller_order_id IS NOT NULL");
            DB::statement("CREATE UNIQUE INDEX shop_chats_shop_unique ON shop_chats (user_id, business_id) WHERE kind = 'shop'");
            DB::statement('CREATE UNIQUE INDEX shop_chat_blocks_unique ON shop_chat_blocks (business_id, user_id, by_side) NULLS NOT DISTINCT');
            DB::statement("CREATE UNIQUE INDEX shop_chat_reports_open_unique ON shop_chat_reports (shop_chat_id, side) WHERE state = 'open'");
        }
    }

    public function down(): void
    {
        foreach (['shop_chat_reports', 'shop_chat_blocks', 'shop_chat_photos', 'shop_chat_messages', 'shop_chats'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
