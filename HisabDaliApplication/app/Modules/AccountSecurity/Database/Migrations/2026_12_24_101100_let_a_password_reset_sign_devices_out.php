<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M01.02 A device can be signed out because the password was set again by SMS (AccountSecurity PasswordReset). Added by hand (batch 19). */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow(['logout', 'user', 'others', 'admin', 'number_change', 'deletion', 'password_reset']);
    }

    public function down(): void
    {
        DB::table('user_devices')->where('revoke_reason', 'password_reset')->update(['revoke_reason' => 'others']);
        $this->allow(['logout', 'user', 'others', 'admin', 'number_change', 'deletion']);
    }

    /** @param list<string> $reasons */
    private function allow(array $reasons): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE user_devices DROP CONSTRAINT IF EXISTS user_devices_revoke_check');
        DB::statement("ALTER TABLE user_devices ADD CONSTRAINT user_devices_revoke_check CHECK (
            (revoked_at IS NULL AND revoke_reason IS NULL)
            OR (revoked_at IS NOT NULL AND revoke_reason IN ('".implode("', '", $reasons)."'))
        )");
    }
};
