<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M66.03 The only writer of schools. A school is an ordinary customer, chosen
 * or new; days to pay are written on that customer (credit_days), where every
 * page reads them. The usual discount counts against the limit of who set it.
 * With lists or orders it is closed, not deleted. Added by hand (batch 39).
 */
final class Schools
{
    /** @return Builder<School> */
    public static function query(Business $b): Builder
    {
        return School::query()->withoutGlobalScope('business')->where('schools.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): School
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with('party')->find($id) ?? abort(404);
    }

    /** Open ones for a form. @return array<string, string> id => name */
    public static function options(Business $b, ?string $keep = null): array
    {
        return self::query($b)->where(fn ($q) => $q->where('state', School::OPEN)->when($keep, fn ($w) => $w->orWhere('id', $keep)))->with('party')->get()->mapWithKeys(fn (School $s) => [(string) $s->getKey() => $s->label()])->sort(fn ($x, $y) => strcoll($x, $y))->all();
    }

    /** $data: party_id or party_name and party_mobile, kind, eiin, contact_post, discount_percent, credit_days, note. @param array<string, mixed> $data @throws SchoolException party, taken, discount */
    public static function add(Business $b, array $data, ?string $userId): School
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::party($b, $data);
            self::query($b)->where('party_id', $party->getKey())->exists() && throw new SchoolException('taken', ['name' => $party->name], 'party_id');
            $school = new School;
            $school->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId] + self::words($b, $data, null, $userId))->save();
            $school->setRelation('party', $party);
            self::days($party, $data);
            CategoryVouchers::giveRole((string) $party->getKey(), 'customer');
            Audit::record('commerce.book_shop.school.created', $school, summary: (string) __('school_orders.audit.school_created', ['name' => $party->name], 'bn'), business: $b);

            return $school;
        });
    }

    /** @param array<string, mixed> $data @throws SchoolException discount */
    public static function change(Business $b, School $school, array $data, ?string $userId): School
    {
        return DB::transaction(function () use ($b, $school, $data, $userId) {
            $row = self::lock($b, (string) $school->getKey());
            $row->forceFill(self::words($b, $data, $row, $userId));
            $fields = array_keys($row->getDirty());
            $row->save();
            self::days($row->party, $data) && $fields[] = 'credit_days';
            $fields === [] || Audit::record('commerce.book_shop.school.updated', $row, summary: (string) __('school_orders.audit.school_updated', ['name' => $row->label()], 'bn'), meta: ['fields' => $fields], business: $b);

            return $row;
        });
    }

    /** Closed or open again; lists, orders and dues stay as they are. */
    public static function setOpen(Business $b, School $school, bool $open): void
    {
        DB::transaction(function () use ($b, $school, $open) {
            $row = self::lock($b, (string) $school->getKey());

            if ($row->isOpen() === $open) {
                return;
            }

            $row->forceFill(['state' => $open ? School::OPEN : School::CLOSED])->save();
            Audit::record('commerce.book_shop.school.'.($open ? 'opened' : 'closed'), $row, summary: (string) __('school_orders.audit.school_'.($open ? 'opened' : 'closed'), ['name' => $row->label()], 'bn'), business: $b);
        });
    }

    /** Written by mistake: gone, the customer stays. Not once there is a list or an order. @throws SchoolException in_use */
    public static function remove(Business $b, School $school): void
    {
        DB::transaction(function () use ($b, $school) {
            $row = self::lock($b, (string) $school->getKey());
            $used = BookList::query()->withoutGlobalScope('business')->where('school_id', $row->getKey())->exists() || SchoolOrder::query()->withoutGlobalScope('business')->where('school_id', $row->getKey())->exists();
            $used && throw new SchoolException('in_use', ['name' => $row->label()]);
            $row->delete();
            Audit::record('commerce.book_shop.school.deleted', $row, summary: (string) __('school_orders.audit.school_deleted', ['name' => $row->label()], 'bn'), business: $b);
        });
    }

    /** Locked, inside a transaction. @throws SchoolException school */
    public static function lock(Business $b, ?string $id): School
    {
        return (Str::isUuid($id) ? self::query($b)->lockForUpdate()->find($id) : null)?->load('party') ?? throw new SchoolException('school', [], 'school_id');
    }

    /** Words of schools and orders of businesses this owner had; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('schools')->whereIn('business_id', $closed)->update(['eiin' => null, 'contact_post' => null, 'note' => null]);
        DB::table('book_lists')->whereIn('business_id', $closed)->update(['note' => null]);
        DB::table('school_orders')->whereIn('business_id', $closed)->whereNotNull('ended_word')->update(['ended_word' => null]);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws SchoolException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine()->find($data['party_id']) ?? throw new SchoolException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $mobile = ($data['party_mobile'] ?? null) ?: null;
        $name === '' && throw new SchoolException('party', [], 'party_id');
        $same = $mobile !== null ? $mine()->where('mobile', $mobile)->first() : $mine()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($same !== null) {
            return $same;
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: (string) __('school_orders.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'school_orders'], business: $b);

        return $party;
    }

    /** @param array<string, mixed> $data */
    private static function days(Party $party, array $data): bool
    {
        // Only who may set the terms of a customer sends it.
        if (! array_key_exists('credit_days', $data)) {
            return false;
        }

        $days = filled($data['credit_days']) ? (int) $data['credit_days'] : null;

        if ($party->credit_days === $days) {
            return false;
        }

        $party->forceFill(['credit_days' => $days])->save();

        return true;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws SchoolException discount */
    private static function words(Business $b, array $data, ?School $was, ?string $userId): array
    {
        $percent = filled($data['discount_percent'] ?? null) && (float) $data['discount_percent'] > 0 ? number_format((float) $data['discount_percent'], 2, '.', '') : null;
        $same = $was !== null && $percent !== null && $was->discount_percent !== null && (float) $was->discount_percent === (float) $percent;

        if ($percent !== null && ! $same) {
            $limit = DiscountLimits::limitFor($b, $userId);
            $limit !== null && (float) $percent > $limit && throw new SchoolException('discount', ['limit' => Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))], 'discount_percent');
        }

        // The one who set it may no longer give so much (or has left): whoever may and saves it now answers for it.
        if ($same && $was->discount_by !== null) {
            $may = fn (?string $id) => ($most = DiscountLimits::limitFor($b, $id)) === null || (float) $percent <= $most;
            $may((string) $was->discount_by) || $userId === null || ! $may($userId) || $same = false;
        }

        return ['kind' => $data['kind'], 'eiin' => ($data['eiin'] ?? null) ?: null, 'contact_post' => ($data['contact_post'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null,
            'discount_percent' => $percent, 'discount_by' => $percent === null ? null : ($same ? $was->discount_by : $userId)];
    }
}
