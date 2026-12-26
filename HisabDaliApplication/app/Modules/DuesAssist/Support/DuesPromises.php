<?php

namespace App\Modules\DuesAssist\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Modules\DuesAssist\Models\DuesPromise;
use App\Modules\FarmerCredits\Support\CollectDays;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartiesSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M36.05 The only place that writes dues_promises. Added by hand (batch 15). */
final class DuesPromises
{
    /** A new promise takes the place of the one before it. */
    public static function set(Business $business, Party $party, string $day, ?int $paisa, ?string $note, ?string $userId): DuesPromise
    {
        return DB::transaction(function () use ($business, $party, $day, $paisa, $note, $userId) {
            Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();
            self::open($business)->where('party_id', $party->getKey())->update(['closed_at' => now()]);
            $promise = new DuesPromise;
            $promise->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'promised_on' => $day, 'amount_paisa' => $paisa, 'note' => $note, 'created_by' => $userId])->save();
            Audit::record('core.party.promise.set', $promise, summary: __('dues_assist.audit.promise', ['party' => $party->name], 'bn'), meta: ['promised_on' => $day], business: $business);

            return $promise;
        });
    }

    public static function takeBack(Business $business, Party $party): void
    {
        self::open($business)->where('party_id', $party->getKey())->update(['closed_at' => now()]);
    }

    /**
     * Promises that count, by customer, with how they stand: ahead (the day is not over), kept (what they said was paid
     * since) or broken. A row that is not saved (exists = false) is the collection day of a farmer's batch (M60.02).
     *
     * @return Collection<string, array{promise: DuesPromise, state: string}>
     */
    public static function standing(Business $business, string $today): Collection
    {
        $promises = self::open($business)->get()->keyBy(fn (DuesPromise $p) => (string) $p->party_id);

        // Batch 36 (M60.02): the collection days of farmers count like a promise; they are read there and not copied here.
        $days = CollectDays::ahead($business, $today);

        if ($promises->isEmpty() && $days === []) {
            return collect();
        }

        $account = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', (string) PartiesSettings::get('credit.account'))->value('id');
        $paid = JournalLine::query()->withoutGlobalScope('business')->join('dues_promises as p', fn ($j) => $j->on('p.party_id', '=', 'ledger_lines.party_id')->whereNull('p.closed_at'))
            ->join('ledger_entries as e', 'e.id', '=', 'ledger_lines.entry_id')
            ->where('ledger_lines.business_id', $business->getKey())->where('p.business_id', $business->getKey())->where('ledger_lines.account_id', $account)
            ->whereColumn('e.posted_at', '>=', 'p.created_at')->whereNull('e.reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->groupBy('ledger_lines.party_id')->selectRaw('ledger_lines.party_id, sum(ledger_lines.credit) as paisa')->pluck('paisa', 'party_id');

        $standing = $promises->map(fn (DuesPromise $p, string $partyId) => ['promise' => $p, 'state' => match (true) {
            $p->amount_paisa !== null && (int) ($paid[$partyId] ?? 0) >= $p->amount_paisa => 'kept',
            $p->promised_on->toDateString() >= $today => 'ahead',
            default => 'broken',
        }]);

        foreach ($days as $partyId => $day) {
            // What the customer said last counts: a promise stands until it is kept, or its day went by and a newer day was set for the batch.
            $said = $standing->get($partyId);

            if ($said === null || $said['state'] === 'kept' || ($said['state'] === 'broken' && (string) $said['promise']->created_at < $day['set_at'])) {
                $standing->put($partyId, ['promise' => (new DuesPromise)->forceFill(['business_id' => $business->getKey(), 'party_id' => $partyId, 'promised_on' => $day['day']]), 'state' => 'ahead']);
            }
        }

        return $standing;
    }

    private static function open(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return DuesPromise::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('closed_at');
    }
}
