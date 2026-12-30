<?php

use App\Modules\Documents\Support\IdentityDocs;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M34 (batch 51): the common documents know which of them is a copy of an
 * NID, passport, birth certificate or visa. The ones that are there are
 * looked at once, by type, title, note and file name; nothing else of them
 * changes. A column with a default is no rewrite of the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->boolean('identity')->default(false));

        DB::table('documents')->select(['id', 'kind', 'title', 'notes', 'original_name'])->orderBy('id')->chunkById(1000, function ($rows) {
            $found = $rows->filter(fn ($d) => IdentityDocs::told((string) $d->kind, [$d->title, $d->notes, pathinfo((string) $d->original_name, PATHINFO_FILENAME)]))->pluck('id')->all();
            $found !== [] && DB::table('documents')->whereIn('id', $found)->update(['identity' => true]);
        });
        \App\Modules\Documents\Support\DocumentTypes::flush();
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('identity'));
    }
};
