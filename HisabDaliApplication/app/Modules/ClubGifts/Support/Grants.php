<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Business;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M51.02 The only writer of the terms of grants. A promise is no income and
 * is never posted: figures() reads what came with this grant from the ledger,
 * and what was spent from its project. Terms with a donor from abroad are
 * written only while Support\Foreign is open. The change log says that terms
 * were written or changed and which fields, never a sum. Added by hand
 * (batch 31).
 */
final class Grants
{
    private const FIELDS = ['name', 'agreed_on', 'promised_paisa', 'purpose', 'from_on', 'until_on', 'report_on', 'reported_on', 'note'];

    public static function query(Business $business): Builder
    {
        return ClubGrant::query()->withoutGlobalScope('business')->where('club_grants.business_id', $business->getKey());
    }

    /**
     * New terms, or others for those that run. A form sent twice (form_key) writes them once.
     *
     * @param  array<string, mixed>  $data  party_id, name, agreed_on, promised_paisa, purpose, operation_id, from_on, until_on, parts (list of day and paisa), report_on, reported_on, note, form_key
     *
     * @throws ClubException who, name_needed, donor_fixed, project, days, parts_sum, over, shut
     */
    public static function save(Business $business, ?ClubGrant $grant, array $data, string $userId): ClubGrant
    {
        return DB::transaction(function () use ($business, $grant, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['club.grants:'.$business->getKey()]);

            if ($grant === null && filled($data['form_key'] ?? null) && ($done = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            $row = $grant === null ? (new ClubGrant)->forceFill(['business_id' => $business->getKey(), 'number' => 1 + (int) self::query($business)->max('number'), 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId])
                : self::query($business)->whereKey($grant->getKey())->lockForUpdate()->firstOrFail();
            $row->state === ClubGrant::OPEN || throw self::no('over', 'name');
            $donor = (string) ($data['party_id'] ?? '');
            $party = Gifts::known($business, $donor, [People::DONOR]) ?? ($row->exists && $donor === (string) $row->party_id ? $row->party : null) ?? throw self::no('who', 'party_id');

            if ($row->exists && (string) $row->party_id !== (string) $party->getKey() && ClubGift::query()->withoutGlobalScope('business')->where('grant_id', $row->getKey())->exists()) {
                throw self::no('donor_fixed', 'party_id');
            }

            $project = blank($data['operation_id'] ?? null) ? null : (string) $data['operation_id'];
            $project === null || $project === $row->operation_id || Works::takes($business, Works::PROGRAM, $project) || throw self::no('project', 'operation_id');

            if (Foreign::isFrom($party)) {
                Foreign::assertOpen($business, 'party_id');
                $project ?? throw new ClubException('project', [], 'operation_id', 'club_foreign');
            }

            filled($data['from_on'] ?? null) && filled($data['until_on'] ?? null) && $data['until_on'] < $data['from_on'] && throw self::no('days', 'until_on');
            $parts = collect((array) ($data['parts'] ?? []))->filter(fn ($p) => is_array($p) && ($p['paisa'] ?? 0) > 0 && filled($p['day'] ?? null))->map(fn (array $p) => ['day' => (string) $p['day'], 'paisa' => (int) $p['paisa']])->sortBy('day')->values()->all();
            array_sum(array_column($parts, 'paisa')) <= (int) $data['promised_paisa'] || throw self::no('parts_sum', 'parts');

            $row->forceFill(['party_id' => $party->getKey(), 'operation_id' => $project, 'parts' => $parts === [] ? null : $parts]);

            foreach (self::FIELDS as $key) {
                array_key_exists($key, $data) && $row->$key = filled($data[$key]) ? $data[$key] : null;
            }

            $new = ! $row->exists;
            $touched = array_values(array_diff(array_keys($row->getDirty()), ['business_id', 'form_key', 'created_by']));
            $row->save();
            ($new || $touched !== []) && self::log($new ? 'created' : 'updated', $row, $new ? [] : ['fields' => $touched]);

            return $row->setRelation('party', $party)->unsetRelation('work');
        });
    }

    /**
     * M51.04 A fund of its own for the money of this grant, made in one press:
     * what it is for, who gave it and until when come from the terms. What
     * comes with the grant from now on goes there; what came before is moved
     * by a person, with a reason. Pressed twice it is made once. Batch 32.
     *
     * @throws ClubException over|VoucherException name_taken, too_many, donor_abroad
     */
    public static function giveFund(Business $business, ClubGrant $grant, ?string $name, string $userId): Fund
    {
        return DB::transaction(function () use ($business, $grant, $name, $userId) {
            $row = self::query($business)->whereKey($grant->getKey())->lockForUpdate()->firstOrFail();

            if ($row->fund_id !== null) {
                return $row->fund()->firstOrFail();
            }

            $row->state === ClubGrant::OPEN || throw self::no('over', 'name');
            $fund = FundBook::add($business, ['kind' => Fund::PURPOSE, 'name' => filled($name) ? $name : FundBook::freeName($business, (string) $row->name), 'what_for' => $row->purpose, 'donor_id' => Gifts::known($business, (string) $row->party_id, [People::DONOR])?->getKey(), 'until_on' => $row->until_on?->toDateString()], $userId);
            $row->forceFill(['fund_id' => $fund->getKey()])->save();
            self::log('updated', $row, ['fields' => ['fund_id']]);

            return $fund;
        });
    }

    /** Done, ended before it was done (with a reason), or open again. @throws ClubException reason */
    public static function move(ClubGrant $grant, string $to, ?string $words = null): ClubGrant
    {
        return DB::transaction(function () use ($grant, $to, $words) {
            $row = ClubGrant::query()->withoutGlobalScope('business')->whereKey($grant->getKey())->lockForUpdate()->firstOrFail();
            in_array($to, ClubGrant::STATES, true) || throw self::no('state', 'state');

            if ($row->state === $to) {
                return $row;
            }

            $words = trim((string) $words);
            $to === ClubGrant::ENDED && mb_strlen($words) < 3 && throw self::no('reason', 'state_words');
            $row->forceFill(['state' => $to, 'state_words' => $to === ClubGrant::ENDED ? $words : null])->save();
            self::log($to, $row);

            return $row;
        });
    }

    /**
     * What came with each grant, what is still to come, and what was spent on
     * its project (null without one). left = came less spent.
     *
     * @param  iterable<ClubGrant>  $grants  of one business
     * @param  ?string  $until  only what the books say up to this day (batch 32)
     * @return array<string, array{came: int, open: int, spent: ?int, left: ?int, project_came: ?int}> by id, in paisa
     */
    public static function figures(Business $business, iterable $grants, ?string $until = null): array
    {
        $grants = collect($grants);
        $came = $grants->isEmpty() ? collect() : Gifts::ledger($business, null, $until)->where('a.is_payment_account', true)->whereIn('g.grant_id', $grants->map(fn (ClubGrant $g) => $g->getKey())->all())->groupBy('g.grant_id')->selectRaw('g.grant_id, sum(l.debit) - sum(l.credit) as paisa')->pluck('paisa', 'grant_id');
        $projects = $grants->pluck('operation_id')->filter()->unique()->values()->all();
        $spent = $projects === [] ? [] : Works::manyFigures((string) $business->getKey(), $projects, $until);

        return $grants->mapWithKeys(function (ClubGrant $g) use ($came, $spent) {
            $in = (int) ($came[$g->getKey()] ?? 0);
            $on = $g->operation_id === null ? null : ($spent[$g->operation_id] ?? ['spent' => 0, 'given' => 0]);

            return [(string) $g->getKey() => ['came' => $in, 'open' => max(0, $g->promised_paisa - $in), 'spent' => $on['spent'] ?? null, 'left' => $on === null ? null : $in - $on['spent'], 'project_came' => $on['given'] ?? null]];
        })->all();
    }

    /**
     * The parts that were agreed with the money laid over them, the oldest first.
     *
     * @return list<array{day: string, paisa: int, left: int, late: bool}>
     */
    public static function parts(ClubGrant $grant, int $came): array
    {
        $today = ClubSettings::today();

        return array_map(function (array $part) use (&$came, $today, $grant) {
            $take = max(0, min($came, $part['paisa']));
            $came -= $take;

            return $part + ['left' => $part['paisa'] - $take, 'late' => $grant->state === ClubGrant::OPEN && $take < $part['paisa'] && $part['day'] < $today];
        }, $grant->dueParts());
    }

    /** Running terms money can be written for, of donors of the country or from abroad. @return array<string, string> */
    public static function options(Business $business, bool $abroad, ?string $keep = null): array
    {
        $far = fn ($q) => $q->selectRaw('1')->from('community_people')->whereColumn('community_people.party_id', 'club_grants.party_id')->where(fn ($w) => $w->whereNotNull('donor_from')->orWhereNotNull('donor_country'));

        return self::query($business)->with('party')->where('state', ClubGrant::OPEN)->when($abroad, fn (Builder $q) => $q->whereExists($far), fn (Builder $q) => $q->whereNotExists($far))
            ->when($keep !== null && Str::isUuid($keep), fn (Builder $q) => $q->orderByRaw('club_grants.id = ? desc', [$keep]))->orderByDesc('agreed_on')->orderByDesc('number')->limit((int) ClubSettings::get('pick_max'))->get()
            ->mapWithKeys(fn (ClubGrant $g) => [(string) $g->getKey() => $g->party?->name.': '.$g->name])->all();
    }

    /** Running terms whose report to the donor is due soon or late. */
    public static function reportsDue(Business $business): Builder
    {
        return self::query($business)->where('state', '!=', ClubGrant::ENDED)->whereNull('reported_on')->whereNotNull('report_on')->where('report_on', '<=', CarbonImmutable::parse(ClubSettings::today())->addDays((int) ClubSettings::get('report_days'))->toDateString())->orderBy('report_on');
    }

    /** "৳১,০০,০০০-এর মধ্যে ৳৪০,০০০ এসেছে". @param array{came: int} $figures */
    public static function cameWords(ClubGrant $grant, array $figures): string
    {
        return (string) __('club_grants.came_of', ['came' => Money::show($figures['came']), 'all' => Money::show($grant->promised_paisa)]);
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, ClubGrant $grant, array $meta = []): void
    {
        Audit::record('community.club.grant.'.$what, $grant, summary: __('club_grants.audit.'.$what, ['number' => $grant->label()], 'bn'), meta: $meta, business: (string) $grant->business_id);
    }

    private static function no(string $reason, string $field): ClubException
    {
        return new ClubException($reason, [], $field, 'club_grants');
    }
}
