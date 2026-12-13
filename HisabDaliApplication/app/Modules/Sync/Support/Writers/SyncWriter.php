<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One synced entity's writer (THE SYNC CONTRACT: SyncEntities::get($e)['writer']
 * is the class name; app($class) gives a callable object). SyncInbox
 * (Agent D) calls it once per change, after its idempotency, module,
 * conflict and lock steps, with the record already found for an update or
 * delete:
 *
 *     $writer = app(SyncEntities::get('party')['writer']);
 *     $record = $writer('create', $business, $user, $data, $clientUuid, null);   // → Model
 *     $record = $writer('update', $business, $user, $data, $clientUuid, $party); // → Model
 *     $writer('delete', $business, $user, $data, $clientUuid, $voucher);         // → its reversal, or null
 *
 * See BaseWriter for how archive, transition and reverse arrive. Each
 * writer works through the owning module's service and the online form's
 * own validation (FR-M25.05-02) and never writes ledger or stock rows
 * itself. Errors: ValidationException, ModelNotFoundException,
 * SyncWriteException (code + text + fields) or the original exception for
 * anything unexpected. Added by hand.
 */
interface SyncWriter
{
    public function __invoke(string $op, Business $business, User $user, array $data, string $clientUuid, ?Model $record = null): ?Model;

    /** The record a change acts on: by id, else by client_uuid; null when there is none. */
    public function find(Business $business, string $id): ?Model;

    /** The record as sent to phones. @return array<string, mixed> */
    public function current(Model $record): array;

    /** Fields of the record that decide its module and keys (voucher_type, asset_type …). @return array<string, mixed> */
    public function describe(Model $record): array;

    /** Does a delete of this entity mean its reversal (posted entries)? */
    public function reverses(): bool;
}
