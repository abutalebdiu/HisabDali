<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M26.02 (batch 49): what the server's own nightly backup writes beside a run: the name of the file, whether it
 * is locked, where the second copy lies, when the file was taken away by the keeping rule, the full copy of the
 * files a smaller one belongs to, and facts to look at after a restore (numbers of rows, digests; no names, no sums).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_runs', function (Blueprint $table) {
            $table->string('file_name', 120)->nullable();
            $table->boolean('encrypted')->default(false);
            $table->string('far_disk', 40)->nullable();
            $table->timestamp('far_at')->nullable();
            $table->string('far_error', 60)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignUuid('full_run_id')->nullable()->constrained('backup_runs')->nullOnDelete();
            $table->jsonb('facts')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::table('backup_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('full_run_id');
            $table->dropColumn(['file_name', 'encrypted', 'far_disk', 'far_at', 'far_error', 'removed_at', 'facts']);
        });
    }
};
