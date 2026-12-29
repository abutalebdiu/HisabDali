<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Business;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\DiagReferrers\Models\DiagReferrerRate;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M77.03 The only writer of diag_referrer_rates: percent of what was paid for
 * a test, or taka for each, from a day on. Which one counts for a test:
 * what was agreed with the doctor himself before what holds for all, then
 * one test before a group before all tests, then the newest that has begun.
 * None is proposed. Nothing is set while ReferralGate is shut, and none
 * begins before the day of the opinion. A rate that is taken off changes
 * nothing that was reckoned (the lines keep it). Added by hand (batch 45).
 */
final class ReferralRates
{
    /** @return Collection<int, DiagReferrerRate> newest first */
    public static function all(Business $b): Collection
    {
        return DiagReferrerRate::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['referrer:id,name', 'test:id,name,kind'])->orderByDesc('starts_on')->orderByDesc('created_at')->orderBy('id')->get();
    }

    /** @param Collection<int, DiagReferrerRate> $rates of all() */
    public static function pick(Collection $rates, string $referrerId, ?string $testId, ?string $kind, string $day): ?DiagReferrerRate
    {
        $fits = $rates->filter(fn (DiagReferrerRate $r) => $r->starts_on->toDateString() <= $day && ($r->referrer_id === null || (string) $r->referrer_id === $referrerId)
            && ($r->test_id === null || (string) $r->test_id === $testId) && ($r->test_kind === null || $r->test_kind === $kind));
        $weight = fn (DiagReferrerRate $r) => ($r->referrer_id === null ? 0 : 3) + ($r->test_id !== null ? 2 : ($r->test_kind !== null ? 1 : 0));

        // all() is newest first, and a sort in PHP keeps that order among equals.
        return $fits->sortByDesc($weight)->first();
    }

    /** What a rate makes of what was paid for one test; never more than that. */
    public static function fee(int $base, ?int $permyriad, ?int $each): int
    {
        return max(0, min($base, $permyriad !== null ? intdiv($base * $permyriad + 5000, 10000) : (int) $each));
    }

    /**
     * @param  array{referrer_id?: ?string, tests?: ?string, how: string, percent?: ?string, each?: ?string, starts_on: string}  $data  tests: '' = all, 'k:blood' = a group, or the id of a test
     *
     * @throws ReferralException shut, gone, test, rate, before_opinion
     */
    public static function add(Business $b, array $data, string $userId): DiagReferrerRate
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            $gate = ReferralGate::assertOpen($b);
            Referrals::lock($b);
            $id = ($data['referrer_id'] ?? null) ?: null;
            $id === null || Referrers::query($b)->whereKey($id)->exists() || throw new ReferralException('gone', [], 'referrer_id');
            $tests = (string) ($data['tests'] ?? '');
            $kind = str_starts_with($tests, 'k:') ? substr($tests, 2) : null;
            $kind === null || in_array($kind, DiagTest::KINDS, true) || throw new ReferralException('test', [], 'tests');
            $test = $tests === '' || $kind !== null ? null : $tests;
            $test === null || DiagTest::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($test)->exists() || throw new ReferralException('test', [], 'tests');
            $percent = $data['how'] === 'percent';
            $value = $data[$percent ? 'percent' : 'each'] ?? null;
            blank($value) && throw new ReferralException('rate', [], $percent ? 'percent' : 'each');
            $data['starts_on'] < $gate->opinion_on->toDateString() && throw new ReferralException('before_opinion', ['day' => Display::date($gate->opinion_on)], 'starts_on');

            $row = new DiagReferrerRate;
            $row->forceFill(['business_id' => $b->getKey(), 'referrer_id' => $id, 'test_id' => $test, 'test_kind' => $kind, 'permyriad' => $percent ? (int) round((float) $value * 100) : null, 'each_paisa' => $percent ? null : Money::toPaisa((string) $value),
                'starts_on' => $data['starts_on'], 'created_by' => $userId])->save();
            Audit::record('health.diagnostic.referrer.rate_added', $row, summary: (string) __('diag_referrers.audit.rate_added', [], 'bn'), business: $b);

            return $row;
        });
    }

    /** Off the list; also while it is shut. */
    public static function remove(Business $b, string $id): void
    {
        DB::transaction(function () use ($b, $id) {
            Referrals::lock($b);
            $row = DiagReferrerRate::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->findOrFail($id);
            $row->delete();
            Audit::record('health.diagnostic.referrer.rate_removed', $row, summary: (string) __('diag_referrers.audit.rate_removed', [], 'bn'), business: $b);
        });
    }

    /** The one that counts today for each of the tests, for a form that shows them. @return array<string, string> */
    public static function doctors(Business $b): array
    {
        return Referrers::query($b)->where('state', DiagReferrer::ACTIVE)->orderByRaw('lower(name)')->pluck('name', 'id')->all();
    }
}
