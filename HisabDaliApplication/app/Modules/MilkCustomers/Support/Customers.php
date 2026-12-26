<?php

namespace App\Modules\MilkCustomers\Support;

use App\Models\Business;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Models\MilkPause;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M58.05 The only writer of milk_customers and milk_pauses. The places on the
 * round are 1, 2, 3 …: who is put on a place moves the others down. Added by
 * hand (batch 36).
 */
final class Customers
{
    /** All of the farm in the order of the round, with party and pauses. @return Collection<int, MilkCustomer> */
    public static function all(Business $b): Collection
    {
        return MilkCustomer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['party', 'pauses'])->orderBy('round_no')->orderBy('created_at')->get();
    }

    /** One of this farm, or 404. */
    public static function find(Business $b, string $id): MilkCustomer
    {
        Str::isUuid($id) || abort(404);

        return MilkCustomer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['party', 'pauses'])->find($id) ?? abort(404);
    }

    /**
     * $data: party_id or party_name, kind, morning_litre, evening_litre,
     * round_no (null: the last), starts_on, stopped_on, note, price_paisa
     * (null: the usual price).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MilkException party, already, many
     */
    public static function add(Business $b, array $data, ?string $userId): MilkCustomer
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::party($b, $data);
            $mine = MilkCustomer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());

            if ((clone $mine)->where('party_id', $party->getKey())->exists()) {
                throw new MilkException('already', ['name' => $party->name], 'party_id');
            }
            if ((clone $mine)->count() >= MilkSettings::get('customers_max')) {
                throw new MilkException('many', ['n' => Display::number(MilkSettings::get('customers_max'))], 'party_id');
            }

            $c = new MilkCustomer;
            $c->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId, 'round_no' => 1 + (int) (clone $mine)->max('round_no')] + self::words($data))->save();
            $c->setRelation('party', $party);
            blank($data['round_no'] ?? null) || self::place($b, $c, (int) $data['round_no']);
            $party->roles()->firstOrCreate(['role_key' => 'customer']);
            Audit::record('agri.livestock.milk.customer.created', $c, summary: (string) __('milk_customers.audit.created', ['name' => $party->name], 'bn'), meta: ['kind' => $c->kind], business: $b);
            blank($data['price_paisa'] ?? null) || Prices::set($b, $c, (int) $data['price_paisa'], $c->starts_on->toDateString(), $userId);

            return $c;
        });
    }

    /** @param array<string, mixed> $data as add(), without the person and the price */
    public static function change(Business $b, MilkCustomer $c, array $data): void
    {
        DB::transaction(function () use ($b, $c, $data) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $c->forceFill(self::words($data));
            $changed = array_keys($c->getDirty());
            $c->save();
            blank($data['round_no'] ?? null) || self::place($b, $c, (int) $data['round_no']);
            $changed === [] || Audit::record('agri.livestock.milk.customer.updated', $c, summary: (string) __('milk_customers.audit.updated', ['name' => $c->party->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
    }

    /** Off the list, only one who never got milk; else he is stopped, so that his bills stay. @throws MilkException has_milk */
    public static function remove(Business $b, MilkCustomer $c): void
    {
        DB::transaction(function () use ($b, $c) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (DB::table('milk_deliveries')->where('milk_customer_id', $c->getKey())->where(fn ($q) => $q->where('qty', '>', 0)->orWhereNotNull('milk_bill_id'))->exists() || DB::table('milk_bills')->where('milk_customer_id', $c->getKey())->exists()) {
                throw new MilkException('has_milk', ['name' => $c->party->name]);
            }

            $c->delete();
            Audit::record('agri.livestock.milk.customer.deleted', $c, summary: (string) __('milk_customers.audit.deleted', ['name' => $c->party->name], 'bn'), business: $b);
        });
    }

    /** "No milk these days": the sheet of the round starts at 0 on them. @throws MilkException pause_days, pause_twice */
    public static function pause(Business $b, MilkCustomer $c, string $from, string $to, ?string $userId): void
    {
        DB::transaction(function () use ($b, $c, $from, $to, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if ($to < $from) {
                throw new MilkException('pause_days', [], 'pause_to');
            }
            if (MilkPause::query()->withoutGlobalScope('business')->where('milk_customer_id', $c->getKey())->where('from_on', '<=', $to)->where('to_on', '>=', $from)->exists()) {
                throw new MilkException('pause_twice', [], 'pause_from');
            }

            (new MilkPause)->forceFill(['business_id' => $b->getKey(), 'milk_customer_id' => $c->getKey(), 'from_on' => $from, 'to_on' => $to, 'created_by' => $userId])->save();
            Audit::record('agri.livestock.milk.customer.paused', $c, summary: (string) __('milk_customers.audit.paused', ['name' => $c->party->name], 'bn'), meta: ['from_on' => $from, 'to_on' => $to], business: $b);
        });
    }

    public static function unpause(Business $b, MilkCustomer $c, string $pauseId): void
    {
        $row = Str::isUuid($pauseId) ? $c->pauses()->whereKey($pauseId)->first() : null;
        $row === null && abort(404);
        $row->delete();
        Audit::record('agri.livestock.milk.customer.unpaused', $c, summary: (string) __('milk_customers.audit.unpaused', ['name' => $c->party->name], 'bn'), meta: ['from_on' => $row->from_on->toDateString(), 'to_on' => $row->to_on->toDateString()], business: $b);
    }

    // ------------------------------------------------------------------ steps

    /** Put one on a place; the others keep their order around him. */
    private static function place(Business $b, MilkCustomer $c, int $place): void
    {
        $ids = MilkCustomer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKeyNot($c->getKey())->orderBy('round_no')->orderBy('created_at')->pluck('id')->all();
        array_splice($ids, max(0, min(count($ids), $place - 1)), 0, [(string) $c->getKey()]);

        foreach ($ids as $i => $id) {
            DB::table('milk_customers')->where('id', $id)->where('round_no', '!=', $i + 1)->update(['round_no' => $i + 1]);
        }

        $c->forceFill(['round_no' => 1 + (int) array_search((string) $c->getKey(), $ids, true)])->syncOriginal();
    }

    /** Chosen, or a new name; one who has exactly this name already is not made twice. @param array<string, mixed> $data */
    private static function party(Business $b, array $data): Party
    {
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());

        if (filled($data['party_id'] ?? null)) {
            return $parties->find($data['party_id']) ?? throw new MilkException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));

        if ($name === '') {
            throw new MilkException('party', [], 'party_name');
        }

        $same = $parties->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($same !== null) {
            return $same;
        }

        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: (string) __('milk_customers.audit.party', ['name' => $party->name], 'bn'), meta: ['source' => 'milk_customers'], business: $b);

        return $party;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $litre = fn (string $k) => blank($data[$k] ?? null) ? null : round((float) $data[$k], 2);

        return ['kind' => ($data['kind'] ?? null) ?: 'house', 'morning_litre' => $litre('morning_litre'), 'evening_litre' => $litre('evening_litre'), 'starts_on' => ($data['starts_on'] ?? null) ?: MilkSettings::today(), 'stopped_on' => ($data['stopped_on'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null];
    }
}
