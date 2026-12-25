<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Controllers\PartyController;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Requests\PartyRequest;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncWriteException;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;

/**
 * Party (M10.01 / M07.01): create, update, archive. The payload is the
 * party form's body (name, mobile, village, roles …), checked by
 * PartyRequest; saving follows PartyController (its creditAndSms() is
 * called, not copied). The phone's id becomes the party's id (FR-ID-02).
 * Parties has no service class yet: if one is added, call it here.
 * Added by hand.
 */
class PartyWriter extends BaseWriter
{
    private const FORM = ['name', 'mobile', 'village', 'address', 'notes', 'trade_name', 'credit_days', 'sms_statement', 'sms_opt_out'];

    protected function entity(): string
    {
        return 'party';
    }

    protected function model(): string
    {
        return Party::class;
    }

    /** With the open roles, which are kept in party_roles, as ConflictRule's merge set (FR-M25.04-18). */
    public function current(Model $record): array
    {
        /** @var Party $record */
        return ['roles' => array_map(fn (string $r) => ['role_key' => $r], $record->roleKeys())] + parent::current($record);
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $valid = FormRunner::run(PartyRequest::class, $data, 'POST', [], $u)->validated();

        $party = new Party($valid);
        $party->id = $clientUuid;
        $party->forceFill($this->call(PartyController::class, 'creditAndSms', $valid, null));

        if ((float) ($valid['opening_amount'] ?? 0) > 0) {
            $party->forceFill([
                'opening_side' => $valid['opening_side'],
                'opening_amount' => (float) $valid['opening_amount'],
                'opening_date' => $valid['opening_date'] ?? now('Asia/Dhaka')->toDateString(),
                'opening_note' => $valid['opening_note'] ?? __('parties.opening_note_default'),
            ]);
        }

        $party->save();
        $party->roles()->createMany(array_map(fn ($r) => ['role_key' => $r], array_values(array_unique(PartyRoles::wanted($valid['roles'], null)))));

        return $party;
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Party $record */
        $values = array_intersect_key($this->formValues($record), array_flip(self::FORM));
        $values['roles'] = $record->roleKeys();
        if ($record->credit_limit_paisa !== null) {
            $values['credit_limit'] = Money::toTaka((int) $record->credit_limit_paisa);
        }

        if (is_array($data['roles'] ?? null)) {
            // A merged list comes as [['role_key' => 'customer'], …] (ConflictRule), the form's as ['customer', …].
            $data['roles'] = array_values(array_map(fn ($r) => is_array($r) ? ($r['role_key'] ?? null) : $r, $data['roles']));
        }

        $valid = FormRunner::run(PartyRequest::class, array_replace($values, $data), 'PUT', ['party' => $record], $u)->validated();
        $before = $record->only(['credit_limit_paisa', 'credit_days']);

        $record->fill($valid)->forceFill($this->call(PartyController::class, 'creditAndSms', $valid, $record))->save();
        PartyRoles::sync($record, PartyRoles::wanted($valid['roles'], $record));

        if ($before !== $record->only(array_keys($before))) {
            Audit::record('core.party.credit_limit.updated', $record,
                summary: __('parties.audit.credit_limit', ['name' => $record->name, 'limit' => $record->credit_limit_paisa === null ? '—' : Money::show((int) $record->credit_limit_paisa)], 'bn'),
                changes: Audit::compare($before, $record->only(array_keys($before))), meta: ['via' => 'sync']);
        }

        return $record;
    }

    /** "বন্ধ করুন": refused while a due is open (FR-M07.01-08), as on the web. */
    protected function archiveRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Party $record */
        if (abs($record->balance()) > 0) {
            throw SyncWriteException::invalid(['status' => __('parties.archive_due', ['name' => $record->name])]);
        }
        // Batch 33 (M54.01): nor somebody who lives in the mess now.
        if (\App\Modules\MessPeople\Support\Members::lives((string) $record->getKey())) {
            throw SyncWriteException::invalid(['status' => __('mess_people.errors.party_here', ['name' => $record->name])]);
        }

        $record->forceFill(['status' => Party::ARCHIVED, 'archived_at' => now()])->save();

        return $record;
    }
}
