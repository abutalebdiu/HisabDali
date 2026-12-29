<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueStaffRate;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M48.03 The only writer of mosque_staff and mosque_staff_rates: who the
 * mosque pays, since when, and the pay of a month from a day on. A person is
 * a party of M10; the role "worker" belongs to HR (owner's rule) and is not
 * given, so somebody new stands there without a role. A mobile that a party
 * has already means that party, after a yes. Sums never go into the audit
 * log. Added by hand (batch 30).
 */
final class Staff
{
    /**
     * @param  array{name: string, mobile?: ?string, post: string, post_words?: ?string, from: string, monthly?: ?int, rate_from?: ?string, pay_day?: ?int, note?: ?string, place?: ?string}  $data  monthly in paisa
     *
     * @throws PayException hr_on, already_here, mobile_taken, post_words
     */
    public static function add(Business $business, array $data, string $userId, bool $same = false): MosqueStaff
    {
        return DB::transaction(function () use ($business, $data, $userId, $same) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            MosquePay::mustBeOwn($business);
            $id = (string) $business->getKey();
            $party = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->lockForUpdate()->first();
            // The same name again is nearly always the same form sent twice.
            $there = MosquePay::staff($id)->whereNull('until_on')->with('party')->get()->first(fn (MosqueStaff $s) => self::plain($s->name()) === self::plain($data['name']));

            if ($there !== null || ($party !== null && MosquePay::staff($id)->where('party_id', $party->getKey())->exists())) {
                throw new PayException('already_here', ['name' => $there?->name() ?? $party->name], 'name');
            }

            if ($party !== null) {
                $same || throw new PayException('mobile_taken', ['name' => $party->name], 'same');
            } else {
                $party = new Party(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
                $party->forceFill(['business_id' => $id])->save();
                Audit::record('core.party.party.created', $party, summary: __('workers.audit_party_created', ['name' => $party->name], 'bn'), meta: ['roles' => []], business: $business);
            }

            $staff = new MosqueStaff;
            $staff->forceFill(['business_id' => $id, 'party_id' => $party->getKey(), 'from_on' => $data['from'], 'created_by' => $userId] + self::columns($data))->save();
            $staff->setRelation('party', $party);

            if (($data['monthly'] ?? 0) > 0) {
                self::keepRate($staff, $data['rate_from'] ?? $data['from'], $data['monthly'], $userId);
            }

            Audit::record(PayHouses::key($business, 'person_added'), $staff, summary: PayHouses::words($business, 'audit.person_added', ['name' => $party->name, 'post' => $staff->postLabel('bn')], 'bn'), business: $business);

            return $staff;
        });
    }

    /** @param array<string, mixed> $data as add(), without the pay @throws PayException hr_on, mobile_taken_other, post_words, until_before */
    public static function change(MosqueStaff $staff, array $data): MosqueStaff
    {
        return DB::transaction(function () use ($staff, $data) {
            $business = Business::query()->whereKey($staff->business_id)->lockForUpdate()->firstOrFail();
            MosquePay::mustBeOwn($business);
            $staff = self::lock($staff);
            $party = Party::query()->withoutGlobalScope('business')->whereKey($staff->party_id)->lockForUpdate()->firstOrFail();
            $other = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $staff->business_id)->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->whereKeyNot($party->getKey())->first();
            $other === null || throw new PayException('mobile_taken_other', ['name' => $other->name], 'mobile');
            $before = collect((array) $staff->earlier)->max('until');
            ($staff->until_on !== null && $data['from'] > $staff->until_on->toDateString()) || ($before !== null && $data['from'] <= $before) ? throw new PayException('until_before', [], 'from') : null;
            $party->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null])->save();
            $party->wasChanged() && Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: $business);
            $staff->forceFill(['from_on' => $data['from']] + self::columns($data));
            $changed = $staff->isDirty();
            $staff->save();
            $staff->setRelation('party', $party);
            $changed && Audit::record(PayHouses::key($business, 'person_changed'), $staff, summary: PayHouses::say('audit.person_changed', ['name' => $party->name], 'bn'), business: $business);

            return $staff;
        });
    }

    /** The pay of a month from a day on; the same day again puts it right. Months that are written stay as they are. @throws PayException hr_on, sum_missing */
    public static function rate(MosqueStaff $staff, string $from, int $monthly, string $userId): void
    {
        DB::transaction(function () use ($staff, $from, $monthly, $userId) {
            $staff = self::lock($staff);
            MosquePay::mustBeOwn($business = Business::query()->findOrFail($staff->business_id));
            $monthly > 0 || throw new PayException('sum_missing', [], 'monthly');
            self::keepRate($staff, $from, $monthly, $userId);
            Audit::record(PayHouses::key($business, 'rate_changed'), $staff, summary: PayHouses::say('audit.rate_changed', ['name' => $staff->name()], 'bn'), meta: ['from' => $from], business: (string) $staff->business_id);
        });
    }

    /** The last day of somebody. What is still owed stays owed. @throws PayException hr_on, until_before, wage_after */
    public static function leave(MosqueStaff $staff, string $until): void
    {
        DB::transaction(function () use ($staff, $until) {
            $staff = self::lock($staff);
            MosquePay::mustBeOwn($business = Business::query()->findOrFail($staff->business_id));
            $until >= $staff->from_on->toDateString() || throw new PayException('until_before', [], 'until');
            $day = CarbonImmutable::parse($until);
            $month = $day->format('Y-m');
            $whole = $day->isSameDay($day->endOfMonth());
            $written = MosqueWage::query()->withoutGlobalScope('business')->where('staff_id', $staff->getKey())->standing()->where('month', $whole ? '>' : '>=', $month)->max('month');
            $written === null || throw new PayException('wage_after', ['month' => MosquePay::month($written)], 'until');
            $staff->forceFill(['until_on' => $until])->save();
            Audit::record(PayHouses::key($business, 'person_left'), $staff, summary: PayHouses::say('audit.person_left', ['name' => $staff->name()], 'bn'), meta: ['until' => $until], business: (string) $staff->business_id);
        });
    }

    /** Somebody is there again, or never went. @throws PayException hr_on, until_before */
    public static function back(MosqueStaff $staff, string $from): void
    {
        DB::transaction(function () use ($staff, $from) {
            $staff = self::lock($staff);
            MosquePay::mustBeOwn($business = Business::query()->findOrFail($staff->business_id));

            if ($staff->until_on === null) {
                return;
            }

            $from > $staff->until_on->toDateString() || throw new PayException('until_before', [], 'back');
            $staff->forceFill(['earlier' => [...array_values((array) $staff->earlier), ['from' => $staff->from_on->toDateString(), 'until' => $staff->until_on->toDateString()]], 'from_on' => $from, 'until_on' => null])->save();
            Audit::record(PayHouses::key($business, 'person_back'), $staff, summary: PayHouses::say('audit.person_back', ['name' => $staff->name()], 'bn'), meta: ['from' => $from], business: (string) $staff->business_id);
        });
    }

    /** Inside a transaction: everything about one person goes one after the other. */
    public static function lock(MosqueStaff $staff): MosqueStaff
    {
        return MosqueStaff::query()->withoutGlobalScope('business')->whereKey($staff->getKey())->with('party')->lockForUpdate()->firstOrFail();
    }

    private static function keepRate(MosqueStaff $staff, string $from, int $monthly, string $userId): void
    {
        $rate = MosqueStaffRate::query()->withoutGlobalScope('business')->where('staff_id', $staff->getKey())->where('from_on', $from)->first() ?? new MosqueStaffRate;
        $rate->forceFill(['business_id' => $staff->business_id, 'staff_id' => $staff->getKey(), 'from_on' => $from, 'monthly_paisa' => $monthly, 'created_by' => $userId])->save();
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(array $data): array
    {
        $data['post'] === 'other' && blank($data['post_words'] ?? null) && throw new PayException('post_words', [], 'post_words');

        return ['post' => $data['post'], 'post_words' => $data['post_words'] ?? null, 'pay_day' => $data['pay_day'] ?? null, 'note' => $data['note'] ?? null]
            // Batch 45 (M76.04): only where the form asked for one of several chambers.
            + (array_key_exists('place', $data) ? ['place_id' => $data['place']] : []);
    }

    private static function plain(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($name)));
    }
}
