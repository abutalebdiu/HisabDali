<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SetOffs\Support\SetOffs;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M69.05 Money between a hotel and its agent.
 *
 *  - guestPaidAgent(): a guest paid the agent, so the agent owes it (voucher
 *    hotel_agent_due). No money moves.
 *  - settle(): commission of the chosen stays is set off against what the
 *    agent owes for them (party_set_off, SetOffs), and the rest is an ordinary
 *    collection or payment. Each paper says in meta.hotel_agent which stays it
 *    is for; AgentBook reads that, nothing is stored beside it.
 *  - Locks: the stay (guestPaidAgent), else the business and then the
 *    agent's party.
 *
 * Added by hand (batch 41).
 */
final class AgentMoney
{
    /**
     * The guest paid the agent and not the hotel: so much of what the guest owes for this stay is owed by its agent now. StayMoney::settle sets it against the bills of the stay as it does a
     * collection; call it after the bills are written, inside your own transaction that holds the stay.
     *
     * @param  int  $paisa  more than nothing and not more than the guest still owes for the stay
     *
     * @throws HotelException none, amount, over_guest
     */
    public static function guestPaidAgent(HotelStay $stay, int $paisa, ?string $userId, ?string $formKey = null): Voucher
    {
        return DB::transaction(function () use ($stay, $paisa, $userId, $formKey) {
            $row = Stays::lock($stay);
            $terms = Agents::of($row) ?? throw new HotelException('hotel_agents.none', [], 'agent');
            $paisa > 0 || throw new HotelException('hotel_agents.amount', [], 'agent');
            $due = StayMoney::figures($row)['due'];
            $paisa <= $due || throw new HotelException('hotel_agents.over_guest', ['left' => Money::show($due)], 'agent');
            $business = Business::query()->findOrFail($row->business_id);

            return Vouchers::create($business, 'hotel_agent_due', ['voucher_date' => HotelStay::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->operation_id, 'client_uuid' => $formKey, 'notes' => (string) __('hotel_agents.papers.due', ['code' => $row->code()], 'bn'),
                'meta' => ['hotel_stay_id' => (string) $row->getKey(), 'hotel_stay_number' => $row->code(), 'allocations' => []]],
                [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, HotelAgentDueType::DUE)->getKey(), 'amount_paisa' => $paisa, 'side' => 'credit', 'meta' => ['agent_id' => (string) $terms->agent->party_id]]], $userId);
        });
    }

    /** The same from the page of the stay, later or in between: once for a form, and set against the bills. @throws HotelException state, none, amount, over_guest */
    public static function guestPaid(HotelStay $stay, int $paisa, string $formKey, string $userId): Voucher
    {
        return DB::transaction(function () use ($stay, $paisa, $formKey, $userId) {
            $row = Stays::lock($stay);
            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', strtolower($formKey))->first();

            if ($again !== null) {
                return $again;
            }

            in_array($row->state, [HotelStay::IN, HotelStay::OUT], true) || throw new HotelException('hotel_agents.not_in', ['state' => $row->stateLabel()], 'agent');
            $voucher = self::guestPaidAgent($row, $paisa, $userId, strtolower($formKey));
            StayMoney::settle($row);

            return $voucher;
        });
    }

    /**
     * What settling some stays comes to: what the agent owes for them, their commission, what is set off, and what is left for one side.
     *
     * @param  array<string, mixed>  $account  of AgentBook::account()
     * @param  list<string>|null  $stayIds  null = all with something left
     * @return array{stays: list<string>, due: int, commission: int, off: int, get: int, give: int}
     */
    public static function reckon(array $account, ?array $stayIds = null): array
    {
        $rows = array_filter($account['rows'], fn (array $r) => ($r['due_left'] !== 0 || $r['commission_left'] !== 0) && ($stayIds === null || in_array($r['id'], $stayIds, true)));
        // Never more than the books say, whatever other papers did since.
        $due = max(0, min($account['due'], array_sum(array_column($rows, 'due_left'))));
        $commission = max(0, min($account['owed'], array_sum(array_column($rows, 'commission_left'))));
        $off = min($due, $commission);

        return ['stays' => array_values(array_column($rows, 'id')), 'due' => $due, 'commission' => $commission, 'off' => $off, 'get' => $due - $off, 'give' => $commission - $off];
    }

    /**
     * "The agent sent so much" for several stays at once, or the hotel pays the agent. The same form twice does it once.
     *
     * @param  array<string, mixed>  $data  form_key, stays (list of ids), got (taka or empty), gave (taka or empty), account_id, day, note
     * @return array{off: int, got: int, gave: int, left: int} left: what is still open of these stays; above zero = the agent owes
     *
     * @throws HotelException no_stays, nothing, both_ways, over_agent, over_us and those of SetOffs, Sales and Vouchers
     */
    public static function settle(Business $b, HotelAgent $agent, array $data, string $userId): array
    {
        return DB::transaction(function () use ($b, $agent, $data, $userId) {
            $party = (string) $agent->party_id;
            $key = strtolower((string) $data['form_key']);
            // The business before the person, as every voucher does: a check-out that writes the commission of this agent waits, and nobody waits for the other.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            SetOffs::hold((string) $b->getKey(), $party, []);
            $done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $party)->whereRaw("meta->'hotel_agent'->>'key' = ?", [$key])->get(['voucher_type', 'total_paisa', 'meta']);

            if ($done->isNotEmpty()) {
                $of = fn (string $type) => (int) $done->where('voucher_type', $type)->sum('total_paisa');

                return ['off' => $of('party_set_off'), 'got' => $of('collection'), 'gave' => $of('supplier_payment'), 'left' => (int) data_get($done->first()->meta, 'hotel_agent.left', 0)];
            }

            $paisa = fn (string $f) => filled($data[$f] ?? null) ? max(0, Money::toPaisa((string) $data[$f])) : 0;
            [$got, $gave] = [$paisa('got'), $paisa('gave')];
            $account = AgentBook::account($b, $agent);
            $r = self::reckon($account, array_values(array_map('strval', (array) ($data['stays'] ?? []))));
            $r['stays'] === [] && throw new HotelException('hotel_agents.no_stays', [], 'stays');
            $got > 0 && $gave > 0 && throw new HotelException('hotel_agents.both_ways', [], 'got');
            $r['off'] + $got + $gave <= 0 && throw new HotelException('hotel_agents.nothing', [], 'got');
            $got > ($most = max(0, $account['due'] - $r['off'])) && throw new HotelException('hotel_agents.over_agent', ['sum' => Money::show($most)], 'got');
            $gave > ($most = max(0, $account['owed'] - $r['off'])) && throw new HotelException('hotel_agents.over_us', ['sum' => Money::show($most)], 'gave');

            $day = filled($data['day'] ?? null) ? (string) $data['day'] : HotelStay::today();
            $note = ($data['note'] ?? null) ?: null;
            // The chosen stays first, the oldest first; what is more goes to the others, and what is more than all names no stay.
            $rows = collect($account['rows'])->reverse()->sortBy(fn (array $x) => in_array($x['id'], $r['stays'], true) ? 0 : 1)->values()->all();
            $open = ['due' => array_column($rows, 'due_left', 'id'), 'commission' => array_column($rows, 'commission_left', 'id')];
            $split = function (string $side, int $sum) use (&$open): array {
                $out = [];

                foreach ($open[$side] as $id => $left) {
                    $take = min($sum, max(0, $left));

                    if ($take > 0) {
                        [$out[$id], $open[$side][$id], $sum] = [$take, $left - $take, $sum - $take];
                    }
                }

                return $out;
            };
            $left = $r['due'] - $r['commission'] - $got + $gave;
            $mark = fn (array $more) => ['key' => $key, 'left' => $left] + $more;

            $r['off'] > 0 && SetOffs::write($b, $party, ['form_key' => (string) Str::uuid7(), 'done_on' => $day, 'goods_paisa' => $r['off'], 'note' => $note ?? (string) __('hotel_agents.papers.set_off', [], 'bn'), 'hotel_agent' => $mark(['due' => $split('due', $r['off']), 'commission' => $split('commission', $r['off'])])], $userId);
            $money = fn (int $sum) => [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($b), 'amount' => Money::toTaka($sum)]];
            $got > 0 && SalesService::createCollection($b, ['party_id' => $party, 'voucher_date' => $day, 'notes' => $note ?? (string) __('hotel_agents.papers.got', [], 'bn'), 'allocate' => false, 'payments' => $money($got), 'meta' => ['hotel_agent' => $mark(['due' => $split('due', $got)])]], $userId);
            $gave > 0 && PurchaseBook::payment($b, ['party_id' => $party, 'voucher_date' => $day, 'notes' => $note ?? (string) __('hotel_agents.papers.gave', [], 'bn'), 'payments' => $money($gave), 'hotel_agent' => $mark(['commission' => $split('commission', $gave)])], $userId);
            Audit::record('service.hotel.agent.settled', $agent, summary: (string) __('hotel_agents.audit.settled', ['name' => $agent->label()], 'bn'), meta: ['stays' => count($r['stays'])], business: $b);

            return ['off' => $r['off'], 'got' => $got, 'gave' => $gave, 'left' => $left];
        }, 3);
    }
}
