<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M83.05, M60, M78 items.closed_kind: what a product was on the shop's own
 * list of medicines when it was taken off it. It stays closed online until
 * somebody puts it on the list again as something else. Written only by
 * Sellers\Support\ClosedGoods. What was taken off before this is found by the
 * audit log, where the kind it had was written down; the round of the night
 * (ListingRefresh::run) then holds its listings. Added by hand (batch 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->string('closed_kind', 20)->nullable());

        foreach (DB::table('audit_logs')->where('event', 'commerce.feed_shop.good.removed')->orderBy('id')->get(['business_id', 'subject_id', 'subject_label']) as $gone) {
            $said = DB::table('audit_logs')->where('subject_id', $gone->subject_id)->where('event', 'commerce.feed_shop.good.created')->value(DB::raw("meta->>'kind'"));

            if (in_array($said, ['medicine', 'vaccine'], true) && filled($gone->subject_label)) {
                DB::table('items')->where('business_id', $gone->business_id)->where('name', $gone->subject_label)->whereNotIn('id', DB::table('feed_goods')->where('business_id', $gone->business_id)->select('item_id'))->update(['closed_kind' => $said]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn('closed_kind'));
    }
};
