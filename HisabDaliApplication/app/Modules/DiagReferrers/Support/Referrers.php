<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Business;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Models\DiagReferralPay;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\DiagReferrers\Models\DiagReferrerRate;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M77.03 The only writer of diag_referrers. A doctor is an ordinary party
 * (supplier), chosen or new; the name on a bill may be written differently.
 * options() is for the chooser on a bill, counts() says how many bills and
 * tests came by each: numbers only. Added by hand (batch 45).
 */
final class Referrers
{
    /** @return Builder<DiagReferrer> */
    public static function query(Business $b): Builder
    {
        return DiagReferrer::query()->withoutGlobalScope('business')->where('diag_referrers.business_id', $b->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $b, string $id): DiagReferrer
    {
        return (Str::isUuid($id) ? self::query($b)->with('party')->find($id) : null) ?? abort(404);
    }

    /** In use for a form, and $keep. @return array<string, string> id => name on a bill */
    public static function options(Business $b, ?string $keep = null): array
    {
        return self::query($b)->where(fn ($q) => $q->where('state', DiagReferrer::ACTIVE)->when(Str::isUuid((string) $keep), fn ($w) => $w->orWhere('id', $keep)))->orderByRaw('lower(name)')->pluck('name', 'id')->all();
    }

    /**
     * How many bills and tests came by each, those left out not counted.
     *
     * @return array<string, array{bills: int, tests: int, month_bills: int, month_tests: int}> by referrer id
     */
    public static function counts(Business $b, ?string $month = null): array
    {
        $from = CarbonImmutable::parse(($month ?? CarbonImmutable::now('Asia/Dhaka')->format('Y-m')).'-01');
        $in = 'b.day between ? and ?';
        $days = [$from->toDateString(), $from->endOfMonth()->toDateString()];

        return DB::table('diag_bills as b')->join('diag_bill_lines as l', 'l.bill_id', '=', 'b.id')->where('b.business_id', $b->getKey())->whereNotNull('b.referrer_id')->where('b.state', 'open')->where('l.state', 'on')->groupBy('b.referrer_id')
            ->selectRaw("b.referrer_id::text as id, count(distinct b.id) as bills, count(*) as tests, count(distinct b.id) filter (where {$in}) as month_bills, count(*) filter (where {$in}) as month_tests", [...$days, ...$days])->get()
            ->mapWithKeys(fn ($r) => [$r->id => ['bills' => (int) $r->bills, 'tests' => (int) $r->tests, 'month_bills' => (int) $r->month_bills, 'month_tests' => (int) $r->month_tests]])->all();
    }

    /**
     * @param  array<string, mixed>  $data  only when new: party_id, or party_name and party_mobile; name (empty = that of the party), state
     *
     * @throws ReferralException party, taken
     */
    public static function save(Business $b, ?DiagReferrer $referrer, array $data, string $userId): DiagReferrer
    {
        return DB::transaction(function () use ($b, $referrer, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $row = $referrer === null ? new DiagReferrer : self::query($b)->with('party')->lockForUpdate()->findOrFail($referrer->getKey());
            $new = ! $row->exists;

            if ($new) {
                $party = self::party($b, $data);
                self::query($b)->where('party_id', $party->getKey())->exists() && throw new ReferralException('taken', ['name' => $party->name], 'party_id');
                $row->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId])->setRelation('party', $party);
                CategoryVouchers::giveRole((string) $party->getKey(), 'supplier');
            }

            $row->forceFill(['name' => trim((string) ($data['name'] ?? '')) ?: ($row->name ?? $row->party->name), 'state' => ($data['state'] ?? null) ?: DiagReferrer::ACTIVE]);
            $fields = array_keys($row->getDirty());
            $row->save();
            $fields === [] || Audit::record('health.diagnostic.referrer.'.($new ? 'created' : 'updated'), $row, summary: (string) __('diag_referrers.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), meta: $new ? [] : ['fields' => $fields], business: $b);

            return $row;
        });
    }

    /** Written by mistake: gone, the party stays. Not once a bill names him or something was reckoned. @throws ReferralException in_use */
    public static function remove(Business $b, DiagReferrer $referrer): void
    {
        DB::transaction(function () use ($b, $referrer) {
            $row = self::query($b)->lockForUpdate()->findOrFail($referrer->getKey());
            $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('referrer_id', $row->getKey())->exists();
            ($of(DiagBill::class) || $of(DiagReferral::class) || $of(DiagReferralPay::class)) && throw new ReferralException('in_use', ['name' => $row->name]);
            DiagReferrerRate::query()->withoutGlobalScope('business')->where('referrer_id', $row->getKey())->delete();
            $row->delete();
            Audit::record('health.diagnostic.referrer.deleted', $row, summary: (string) __('diag_referrers.audit.deleted', ['name' => $row->name], 'bn'), business: $b);
        });
    }

    /** The owner deletes the account: doctors, rates and sums of the closed centres go; the people go with the parties, the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('diag_bills')->whereIn('business_id', clone $closed)->update(['referrer_id' => null]);

        // Lines go with their reckoning.
        foreach (['diag_referral_pays', 'diag_referrals', 'diag_referrer_rates', 'diag_referrers'] as $table) {
            DB::table($table)->whereIn('business_id', clone $closed)->delete();
        }
    }

    /** @param array<string, mixed> $data @throws ReferralException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine()->find($data['party_id']) ?? throw new ReferralException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $mobile = ($data['party_mobile'] ?? null) ?: null;
        mb_strlen($name) < 2 && throw new ReferralException('party', [], 'party_name');
        $same = $mobile !== null ? $mine()->where('mobile', $mobile)->first() : $mine()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($same !== null) {
            return $same;
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: (string) __('diag_referrers.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'diag_referrers'], business: $b);

        return $party;
    }
}
