<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.04 Party roles (SRS R1 Part 4a M10.04): a role can be closed and
 * opened again (party_roles.archived_at, FR-M10.04-04) instead of being
 * deleted, so past entries keep their role. The catalogue grows by
 * driver (চালক) and guarantor (জামিনদার) from module plan v4.3.
 *
 * Not added here: party_roles.default_rate (the worker's daily wage stays
 * on labour_workers, Labour module) and parties.version (no sync yet).
 */
return new class extends Migration
{
    private const OLD = "'customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower'";

    private const NEW = "'customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor'";

    public function up(): void
    {
        Schema::table('party_roles', function (Blueprint $table) {
            // NULL = the role is open; a time = closed ("এই ভূমিকা বন্ধ"), shown grey and left out of pickers.
            $table->timestamp('archived_at')->nullable()->after('role_key');
            $table->index(['party_id', 'archived_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE party_roles DROP CONSTRAINT IF EXISTS party_roles_key_check');
            DB::statement('ALTER TABLE party_roles ADD CONSTRAINT party_roles_key_check CHECK (role_key IN ('.self::NEW.'))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("DELETE FROM party_roles WHERE role_key IN ('driver', 'guarantor')");
            DB::statement('ALTER TABLE party_roles DROP CONSTRAINT IF EXISTS party_roles_key_check');
            DB::statement('ALTER TABLE party_roles ADD CONSTRAINT party_roles_key_check CHECK (role_key IN ('.self::OLD.'))');
        }

        Schema::table('party_roles', function (Blueprint $table) {
            $table->dropIndex(['party_id', 'archived_at']);
            $table->dropColumn('archived_at');
        });
    }
};
