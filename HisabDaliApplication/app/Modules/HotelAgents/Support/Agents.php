<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Models\HotelAgentStay;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M69.05 The only writer of hotel_agents and of what was agreed with one for
 * a stay (hotel_agent_stays). An agent is an ordinary party, customer and
 * supplier at once, chosen or new. No percent and no name is proposed.
 * Changing an agent changes no booking that was made already. What it owes
 * and is owed is read from the books (AgentBook). Added by hand (batch 41).
 */
final class Agents
{
    /** @return Builder<HotelAgent> */
    public static function query(Business $b): Builder
    {
        return HotelAgent::query()->withoutGlobalScope('business')->where('hotel_agents.business_id', $b->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $b, string $id): HotelAgent
    {
        return (Str::isUuid($id) ? self::query($b)->with('party')->find($id) : null) ?? abort(404);
    }

    /** Open ones for a form, and $keep. @return array<string, string> id => name */
    public static function options(Business $b, ?string $keep = null): array
    {
        return self::query($b)->where(fn ($q) => $q->where('state', HotelAgent::OPEN)->when(Str::isUuid((string) $keep), fn ($w) => $w->orWhere('id', $keep)))->with('party')->get()->mapWithKeys(fn (HotelAgent $a) => [(string) $a->getKey() => $a->label()])->sort(fn ($x, $y) => strcoll($x, $y))->all();
    }

    /**
     * @param  array<string, mixed>  $data  only when new: party_id, or party_name and party_mobile; percent (typed, "12.5"; empty = nothing agreed), base, taker, state, note
     *
     * @throws HotelException party, taken
     */
    public static function save(Business $b, ?HotelAgent $agent, array $data, string $userId): HotelAgent
    {
        return DB::transaction(function () use ($b, $agent, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $row = $agent === null ? new HotelAgent : self::query($b)->with('party')->lockForUpdate()->findOrFail($agent->getKey());
            $new = ! $row->exists;

            if ($new) {
                $party = self::party($b, $data);
                self::query($b)->where('party_id', $party->getKey())->exists() && throw new HotelException('hotel_agents.taken', ['name' => $party->name], 'party_id');
                $row->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId])->setRelation('party', $party);
                CategoryVouchers::giveRole((string) $party->getKey(), 'customer');
                CategoryVouchers::giveRole((string) $party->getKey(), 'supplier');
            }

            $row->forceFill(['permyriad' => self::permyriad($data['percent'] ?? null), 'base' => $data['base'], 'taker' => $data['taker'], 'state' => $data['state'] ?? HotelAgent::OPEN, 'note' => ($data['note'] ?? null) ?: null]);
            $fields = array_keys($row->getDirty());
            $row->save();
            $fields === [] || Audit::record('service.hotel.agent.'.($new ? 'created' : 'updated'), $row, summary: (string) __('hotel_agents.audit.'.($new ? 'created' : 'updated'), ['name' => $row->label()], 'bn'), meta: $new ? [] : ['fields' => $fields], business: $b);

            return $row;
        });
    }

    /** Written by mistake: gone, the party stays. Not once it has a booking. @throws HotelException in_use */
    public static function remove(Business $b, HotelAgent $agent): void
    {
        DB::transaction(function () use ($b, $agent) {
            $row = self::query($b)->with('party')->lockForUpdate()->findOrFail($agent->getKey());
            (HotelAgentStay::query()->withoutGlobalScope('business')->where('agent_id', $row->getKey())->exists() || Stays::query($b)->where('agent_id', $row->getKey())->exists()) && throw new HotelException('hotel_agents.in_use', ['name' => $row->label()]);
            $row->delete();
            Audit::record('service.hotel.agent.deleted', $row, summary: (string) __('hotel_agents.audit.deleted', ['name' => $row->label()], 'bn'), business: $b);
        });
    }

    // -------------------------------------------------------- one booking

    /** What was agreed for this stay, or null when no agent sent it. */
    public static function of(HotelStay $stay): ?HotelAgentStay
    {
        return HotelAgentStay::query()->withoutGlobalScope('business')->with('agent.party')->where('stay_id', $stay->getKey())->first();
    }

    /**
     * Called by Stays when a booking is made or its agent changed, in its transaction: the terms of the agent are copied, so that a later change of them changes nothing here.
     *
     * @param  array<string, mixed>  $data  of the booking; not read
     *
     * @throws HotelException gone, agent_money
     */
    public static function booked(HotelStay $stay, array $data, string $userId): void
    {
        $row = HotelAgentStay::query()->withoutGlobalScope('business')->where('stay_id', $stay->getKey())->lockForUpdate()->first();
        $id = $stay->agent_id === null ? null : (string) $stay->agent_id;

        if ((string) $row?->agent_id === (string) $id) {
            return;
        }
        if ($row !== null) {
            self::hasMoney($row) && throw new HotelException('hotel_agents.agent_money', ['name' => (string) $row->agent?->label()], 'agent_id');
            $row->delete();
        }
        if ($id === null) {
            return;
        }

        $agent = HotelAgent::query()->withoutGlobalScope('business')->where('business_id', $stay->business_id)->where('state', HotelAgent::OPEN)->find($id) ?? throw new HotelException('hotel_agents.gone', [], 'agent_id');
        (string) $agent->party_id === (string) $stay->party_id && throw new HotelException('hotel_agents.same_party', [], 'agent_id');
        (new HotelAgentStay)->forceFill(['business_id' => $stay->business_id, 'stay_id' => $stay->getKey(), 'agent_id' => $id, 'permyriad' => $agent->permyriad, 'base' => $agent->base, 'taker' => $agent->taker])->save();
        // Nights that were billed before he was named: no bill may follow that would write their commission.
        $stay->state === HotelStay::BOOKED || Commissions::sync($stay, $userId);
    }

    /**
     * Another agreement for this one stay, or a commission that somebody types with a word; the commission is set right at once.
     *
     * @param  array<string, mixed>  $data  percent, base, taker, net (taka: what the hotel gets for the rooms; then the percent does not count), commission (taka; empty = as reckoned), word (needed with commission)
     *
     * @throws HotelException none, word, typed_early and those of Vouchers
     */
    public static function agree(HotelStay $stay, array $data, string $userId): HotelAgentStay
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $now = Stays::lock($stay);
            $row = HotelAgentStay::query()->withoutGlobalScope('business')->with('agent.party')->where('stay_id', $now->getKey())->lockForUpdate()->first() ?? throw new HotelException('hotel_agents.none');
            $typed = filled($data['commission'] ?? null) ? Money::toPaisa((string) $data['commission']) : null;
            $word = trim((string) ($data['word'] ?? ''));
            $typed !== null && mb_strlen($word) < 3 && throw new HotelException('hotel_agents.word', [], 'word');
            $row->forceFill(['permyriad' => self::permyriad($data['percent'] ?? null), 'base' => $data['base'] ?? $row->base, 'taker' => $data['taker'] ?? $row->taker, 'net_paisa' => filled($data['net'] ?? null) ? Money::toPaisa((string) $data['net']) : null,
                'typed_paisa' => $typed, 'typed_word' => $typed === null ? null : mb_substr($word, 0, 200), 'typed_off' => $typed !== null && $now->isOff()]);
            $fields = array_keys($row->getDirty());
            $row->save();
            $fields === [] || Audit::record('service.hotel.agent.agreed', $now->operation, summary: (string) __('hotel_agents.audit.agreed', ['name' => $row->agent->label(), 'code' => $now->code()], 'bn'), meta: ['fields' => $fields], business: (string) $now->business_id);
            Commissions::sync($now, $userId, null, true);

            return $row;
        });
    }

    /** Does something stand in the books between the hotel and the agent for this stay? */
    public static function hasMoney(HotelAgentStay $row): bool
    {
        $of = fn () => Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('status', Voucher::POSTED);

        return Commissions::standing($row)->exists() || $of()->where('voucher_type', 'hotel_agent_due')->whereRaw("meta->>'hotel_stay_id' = ?", [(string) $row->stay_id])->exists();
    }

    /** The owner deletes the account: words about agents in the closed businesses go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('hotel_agents')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('hotel_agent_stays')->whereIn('business_id', clone $closed)->update(['typed_word' => null]);
    }

    // -------------------------------------------------------------- inside

    /** "12.5" to 1250. */
    private static function permyriad(mixed $percent): ?int
    {
        return filled($percent) ? (int) round((float) $percent * 100) : null;
    }

    /** @param array<string, mixed> $data @throws HotelException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine()->find($data['party_id']) ?? throw new HotelException('hotel_agents.party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $mobile = ($data['party_mobile'] ?? null) ?: null;
        mb_strlen($name) < 2 && throw new HotelException('hotel_agents.party', [], 'party_id');
        $same = $mobile !== null ? $mine()->where('mobile', $mobile)->first() : $mine()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($same !== null) {
            return $same;
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: (string) __('hotel_agents.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'hotel_agents'], business: $b);

        return $party;
    }
}
