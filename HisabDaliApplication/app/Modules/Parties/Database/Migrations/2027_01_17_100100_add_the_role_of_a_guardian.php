<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M73.01, M74.02 The father, mother or guardian of a student is somebody of
 * the party list (M10) with a role of the own (batch 43), offered only while
 * M73 or M74 is on (PartiesSettings role_modules).
 * Going back closes nothing: who had only this role stays, as a customer.
 * Added by hand (batch 43).
 */
return new class extends Migration
{
    private const OLD = "'customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor', 'member', 'donor', 'tenant'";

    public function up(): void
    {
        $this->allow(self::OLD.", 'guardian'");
    }

    public function down(): void
    {
        DB::statement("INSERT INTO party_roles (id, party_id, role_key, created_at, updated_at) SELECT gen_random_uuid(), x.party_id, 'customer', now(), now() FROM (SELECT DISTINCT r.party_id FROM party_roles r WHERE r.role_key = 'guardian' AND NOT EXISTS (SELECT 1 FROM party_roles o WHERE o.party_id = r.party_id AND o.role_key <> 'guardian')) x");
        DB::statement("DELETE FROM party_roles WHERE role_key = 'guardian'");
        $this->allow(self::OLD);
    }

    private function allow(string $roles): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE party_roles DROP CONSTRAINT IF EXISTS party_roles_key_check');
            DB::statement('ALTER TABLE party_roles ADD CONSTRAINT party_roles_key_check CHECK (role_key IN ('.$roles.'))');
        }
    }
};
