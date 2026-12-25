<?php

namespace App\Modules\RentTerms\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentTerms\Models\RentAgreement;
use App\Modules\RentTerms\Models\RentAgreementRent;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M55.02 The only writer of rent_agreements and rent_agreement_rents: what
 * was agreed with a tenant, the next term, the rises of the rent and the end.
 *
 * One agreement is open for a tenancy at a time; the next term closes the one
 * before it on the day before. When the last day of a term is over and nobody
 * wrote anything, the same terms go on. The rent changes only when the
 * landlord presses: a rise the agreement speaks of is worked out and shown,
 * never written by itself. The change log names the unit and the days, never
 * a sum, a name or a word. Added by hand (batch 34).
 */
final class Agreements
{
    // ------------------------------------------------------------------ reading

    /** The one that holds on that day; null when nothing is written for it. */
    public static function on(RentTenancy $tenancy, string $day): ?RentAgreement
    {
        return self::all($tenancy)->first(fn (RentAgreement $a) => $a->starts_on->toDateString() <= $day && ($a->closed_on === null || $a->closed_on->toDateString() >= $day));
    }

    /** Paisa for a whole month, the rises that were confirmed counted in; null when nothing is written for that day. */
    public static function rentOn(RentTenancy $tenancy, string $day): ?int
    {
        $agreement = self::on($tenancy, $day);

        return $agreement === null ? null : self::rentOf($agreement, $day);
    }

    /** Paisa for a whole month under this agreement on a day. */
    public static function rentOf(RentAgreement $agreement, string $day): int
    {
        $last = $agreement->rents->filter(fn (RentAgreementRent $r) => ! $r->skipped && $r->from_month->toDateString() <= $day)->last();

        return $last === null ? (int) $agreement->content()['rent'] : (int) $last->rent();
    }

    /** Every agreement of a tenancy, the last one first. A list loads "agreements.rents" beforehand. @return Collection<int, RentAgreement> */
    public static function all(RentTenancy $tenancy): Collection
    {
        return $tenancy->relationLoaded('agreements') ? $tenancy->agreements : $tenancy->agreements()->with('rents')->get();
    }

    /** The open one, or the last one of a tenant who left. */
    public static function latest(RentTenancy $tenancy): ?RentAgreement
    {
        $all = self::all($tenancy);

        return $all->first(fn (RentAgreement $a) => $a->isOpen()) ?? $all->first();
    }

    /** @return Builder<RentAgreement> */
    public static function query(Business $business): Builder
    {
        return RentAgreement::query()->withoutGlobalScope('business')->where('rent_agreements.business_id', $business->getKey());
    }

    /** Open agreements of tenants who are here, by house and unit. @return Collection<int, RentAgreement> */
    public static function open(Business $business): Collection
    {
        return self::query($business)->where('status', RentAgreement::OPEN)->whereIn('tenancy_id', RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->now()->select('id'))
            ->with(['rents', 'tenancy.party', 'tenancy.unit.house'])->get()->sort(fn (RentAgreement $a, RentAgreement $b) => strnatcasecmp($a->tenancy->unit->fullLabel(), $b->tenancy->unit->fullLabel()) ?: strcmp((string) $a->tenancy->party?->name, (string) $b->tenancy->party?->name))->values();
    }

    /** Is the term over or nearly over? @param int|null $days the longest step when empty */
    public static function isEnding(RentAgreement $agreement, ?int $days = null): bool
    {
        return $agreement->isOpen() && $agreement->ends_on !== null && self::daysLeft($agreement) <= ($days ?? max((array) RentSettings::get('term_steps')));
    }

    /** Below 0 = the last day is over. */
    public static function daysLeft(RentAgreement $agreement): int
    {
        return (int) CarbonImmutable::parse(RentSettings::today())->diffInDays(CarbonImmutable::parse($agreement->ends_on->toDateString()), false);
    }

    /**
     * The rise the agreement speaks of, when its month is near or over.
     *
     * @return array{month: string, from: int, to: int}|null month = Y-m-01; sums in paisa, the new one in whole taka
     */
    public static function riseDue(RentAgreement $agreement, ?int $days = null): ?array
    {
        if (! $agreement->isOpen() || $agreement->rise_on === null || $agreement->rise_on->toDateString() > CarbonImmutable::parse(RentSettings::today())->addDays($days ?? (int) RentSettings::get('rise_days'))->toDateString()) {
            return null;
        }

        $month = $agreement->rise_on->toDateString();
        $from = self::rentOf($agreement, $month);

        return ['month' => $month, 'from' => $from, 'to' => self::risen($agreement, $from)];
    }

    /** The rent after one rise, in whole taka. */
    public static function risen(RentAgreement $agreement, int $rent): int
    {
        $c = $agreement->content();
        $more = $c['rise_kind'] === 'percent' ? $rent * (float) $c['rise'] / 100 : (int) $c['rise'];

        return (int) round(($rent + $more) / 100) * 100;
    }

    /**
     * What the law says about it, as calm hints (keys of lang rent_agreements.law).
     *
     * @return list<string> advance (above one month's rent), rise (within two years)
     */
    public static function hints(RentAgreement $agreement): array
    {
        $c = $agreement->content();

        return array_values(array_filter([(int) $c['advance'] > (int) $c['rent'] ? 'advance' : null, $c['rise_every'] !== null && (int) $c['rise_every'] < 24 ? 'rise' : null]));
    }

    // ------------------------------------------------------------------ writing

    /**
     * The first agreement of a tenancy, or one after the last was ended.
     *
     * @param  array<string, mixed>  $data  starts_on, ends_on and the keys of RentAgreement::HIDDEN (sums in paisa), rise_on (Y-m), before_advance and before_due (paisa: what stood before HisabDali), form_key
     *
     * @throws RentException has_one, rent, before_in, starts_later, ends_first, over_lap
     */
    public static function write(RentTenancy $tenancy, array $data, string $userId): RentAgreement
    {
        return DB::transaction(function () use ($tenancy, $data, $userId) {
            [$business, $tenancy] = self::fresh($tenancy);

            if (($done = self::sent($business, $data)) !== null) {
                return $done;
            }

            self::all($tenancy)->contains(fn (RentAgreement $a) => $a->isOpen()) && throw self::no('has_one');
            $row = self::put($tenancy, $data, $userId);
            self::before($tenancy, $data, $userId);
            self::log('written', $row);

            return $row;
        });
    }

    /** The next term: the one before it ends the day before. @param array<string, mixed> $data @throws RentException as write(), not_open, next_before, raised_later */
    public static function renew(RentAgreement $agreement, array $data, string $userId): RentAgreement
    {
        return DB::transaction(function () use ($agreement, $data, $userId) {
            [$business, $tenancy] = self::fresh($agreement->tenancy);

            if (($done = self::sent($business, $data)) !== null) {
                return $done;
            }

            $old = self::row($agreement);
            $old->isOpen() || throw self::no('not_open');
            $start = (string) $data['starts_on'];
            $start <= $old->starts_on->toDateString() && throw self::no('next_before', ['date' => Display::date($old->starts_on)], 'starts_on');
            $old->rents->contains(fn (RentAgreementRent $r) => $r->from_month->toDateString() >= $start) && throw self::no('raised_later', [], 'starts_on');
            $old->forceFill(['status' => RentAgreement::CLOSED, 'closed_on' => CarbonImmutable::parse($start)->subDay()->toDateString()])->save();
            $row = self::put($tenancy, $data, $userId);
            self::log('renewed', $row);

            return $row;
        });
    }

    /** Something was written wrong. Bills that are made already keep their rent. @param array<string, mixed> $data @throws RentException as write() */
    public static function change(RentAgreement $agreement, array $data): RentAgreement
    {
        return DB::transaction(function () use ($agreement, $data) {
            [, $tenancy] = self::fresh($agreement->tenancy);
            $row = self::row($agreement);
            self::fill($row, $tenancy, $data);
            $fields = array_values(array_diff(array_keys($row->getDirty()), ['data_enc', 'told_step', 'told_rise_on']));
            $touched = $row->isDirty();
            $row->save();
            $touched && self::log('changed', $row, ['fields' => $fields]);

            return $row->refresh();
        });
    }

    /** It ends and no other one follows. @throws RentException not_open, end_before, end_later */
    public static function end(RentAgreement $agreement, string $day): RentAgreement
    {
        return DB::transaction(function () use ($agreement, $day) {
            self::fresh($agreement->tenancy);
            $row = self::row($agreement);
            $row->isOpen() || throw self::no('not_open');
            $day < $row->starts_on->toDateString() && throw self::no('end_before', ['date' => Display::date($row->starts_on)], 'day');
            $last = max((string) $row->ends_on?->toDateString(), CarbonImmutable::parse(RentSettings::today())->addDays((int) RentSettings::get('ahead_days'))->toDateString());
            $day > $last && throw self::no('end_later', ['date' => Display::date(CarbonImmutable::parse($last))], 'day');
            $row->forceFill(['status' => RentAgreement::CLOSED, 'closed_on' => $day])->save();
            self::log('ended', $row);

            return $row;
        });
    }

    /** The end was a mistake. @throws RentException followed */
    public static function reopen(RentAgreement $agreement): RentAgreement
    {
        return DB::transaction(function () use ($agreement) {
            [, $tenancy] = self::fresh($agreement->tenancy);
            $row = self::row($agreement);

            if (! $row->isOpen()) {
                self::all($tenancy)->first()?->is($row) || throw self::no('followed');
                $row->forceFill(['status' => RentAgreement::OPEN, 'closed_on' => null])->save();
                self::log('reopened', $row);
            }

            return $row;
        });
    }

    /** Written by mistake: gone; the one it had followed holds again. @throws RentException followed */
    public static function remove(RentAgreement $agreement): void
    {
        DB::transaction(function () use ($agreement) {
            [, $tenancy] = self::fresh($agreement->tenancy);
            $row = self::row($agreement);
            $all = self::all($tenancy);
            $all->first()?->is($row) || throw self::no('followed');
            self::log('removed', $row);
            $row->delete();
            $before = $all->get(1);

            // Only the one this took the place of; one that was ended on its own stays ended.
            if ($before?->closed_on !== null && $before->closed_on->addDay()->isSameDay($row->starts_on)) {
                $before->forceFill(['status' => RentAgreement::OPEN, 'closed_on' => null])->save();
            }
        });
    }

    /** The landlord confirms the rent of a whole month from a month on (Y-m). @throws RentException not_open, rent, month_before, month_later, month_there */
    public static function raise(RentAgreement $agreement, int $paisa, string $month, string $userId): RentAgreementRent
    {
        return self::rise($agreement, $month, $paisa, $userId);
    }

    /** "Not this time": the next rise is a whole round later. @throws RentException not_open, no_rise */
    public static function skip(RentAgreement $agreement, string $userId): RentAgreementRent
    {
        $agreement->rise_on === null && throw self::no('no_rise');

        return self::rise($agreement, $agreement->rise_on->format('Y-m'), null, $userId);
    }

    /** The last rise (or the last one left out) taken back. @throws RentException not_last */
    public static function undoRise(RentAgreementRent $rent): void
    {
        DB::transaction(function () use ($rent) {
            self::fresh($rent->agreement->tenancy);
            $row = self::row($rent->agreement);
            $row->rents->last()?->is($rent) || throw self::no('not_last');
            $row->forceFill(['rise_on' => $rent->was_due_on])->save();
            $rent->delete();
            self::log('rise_undone', $row, ['month' => $rent->from_month->format('Y-m')]);
        });
    }

    // ------------------------------------------------------------------ steps

    private static function rise(RentAgreement $agreement, string $month, ?int $paisa, string $userId): RentAgreementRent
    {
        return DB::transaction(function () use ($agreement, $month, $paisa, $userId) {
            self::fresh($agreement->tenancy);
            $row = self::row($agreement);
            $row->isOpen() || throw self::no('not_open');
            $first = CarbonImmutable::parse($month.'-01');
            $last = $row->rents->last();

            // Pressed twice: the first one stands.
            if ($last !== null && $last->from_month->isSameDay($first) && $last->rent() === $paisa) {
                return $last;
            }

            $paisa !== null && $paisa <= 0 && throw self::no('rent', [], 'rent');
            $first->format('Y-m') < $row->starts_on->format('Y-m') && throw self::no('month_before', ['month' => TermWords::month($row->starts_on->format('Y-m'))], 'month');
            $first->toDateString() > CarbonImmutable::parse(RentSettings::today())->startOfMonth()->addYear()->toDateString() && throw self::no('month_later', [], 'month');
            $last !== null && $last->from_month->toDateString() >= $first->toDateString() && throw self::no('month_there', ['month' => TermWords::month($last->from_month->format('Y-m'))], 'month');
            $new = new RentAgreementRent;
            $new->forceFill(['business_id' => $row->business_id, 'agreement_id' => $row->getKey(), 'from_month' => $first->toDateString(), 'was_due_on' => $row->rise_on?->toDateString(), 'skipped' => $paisa === null, 'created_by' => $userId]);
            $new->data = $paisa === null ? null : Houses::pack(['rent' => $paisa]);
            $new->save();
            $every = $row->content()['rise_every'];
            $every === null || $row->forceFill(['rise_on' => $first->addMonths((int) $every)->toDateString()])->save();
            self::log($paisa === null ? 'rise_skipped' : 'raised', $row, ['month' => $first->format('Y-m')]);

            return $new;
        });
    }

    /** @param array<string, mixed> $data */
    private static function put(RentTenancy $tenancy, array $data, string $userId): RentAgreement
    {
        $row = new RentAgreement;
        $row->forceFill(['business_id' => $tenancy->business_id, 'tenancy_id' => $tenancy->getKey(), 'form_key' => isset($data['form_key']) ? strtolower((string) $data['form_key']) : null, 'created_by' => $userId]);
        self::fill($row, $tenancy, $data);
        $row->save();

        return $row->setRelation('tenancy', $tenancy);
    }

    /** @param array<string, mixed> $data */
    private static function fill(RentAgreement $row, RentTenancy $tenancy, array $data): void
    {
        $start = (string) ($data['starts_on'] ?? $row->starts_on?->toDateString());
        $end = array_key_exists('ends_on', $data) ? $data['ends_on'] : $row->ends_on?->toDateString();
        $today = CarbonImmutable::parse(RentSettings::today());
        $start < $tenancy->from_on->toDateString() && throw self::no('before_in', ['date' => Display::date($tenancy->from_on)], 'starts_on');
        $start > $today->addDays((int) RentSettings::get('agree_ahead_days'))->toDateString() && throw self::no('starts_later', [], 'starts_on');
        $end !== null && $end <= $start && throw self::no('ends_first', [], 'ends_on');
        $row->closed_on !== null && $row->closed_on->toDateString() < $start && throw self::no('ends_first', [], 'starts_on');

        // The neighbours: nothing may hold on the same day.
        foreach (self::all($tenancy)->reject(fn (RentAgreement $o) => $o->is($row)) as $other) {
            $apart = $other->starts_on->toDateString() > $start ? $row->closed_on !== null && $row->closed_on->lessThan($other->starts_on) : $other->closed_on !== null && $other->closed_on->toDateString() < $start;
            $apart || throw self::no('over_lap', ['date' => Display::date($other->starts_on), 'until' => $other->closed_on === null ? '' : Display::date($other->closed_on)], 'starts_on');
        }

        $old = $row->content();
        $new = array_replace($old, array_intersect_key(Houses::clean($data), array_flip(RentAgreement::HIDDEN)));
        (int) $new['rent'] > 0 || throw self::no('rent', [], 'rent');

        if ($new['rise_kind'] === null || (float) $new['rise'] <= 0 || (int) $new['rise_every'] < 1) {
            $new = ['rise_kind' => null, 'rise' => null, 'rise_every' => null] + $new;
        }
        foreach (['advance', 'set_off', 'notice'] as $key) {
            // 0 and empty say the same.
            $new[$key] = (int) $new[$key] === 0 ? null : (int) $new[$key];
        }

        $moved = ! $row->exists || $start !== $row->starts_on->toDateString() || $new['rise_every'] !== $old['rise_every'];
        $row->forceFill(['starts_on' => $start, 'ends_on' => $end]);
        $row->isDirty('ends_on') && $row->told_step = null;
        $packed = (string) Houses::pack($new);
        $packed === $row->data || $row->data = $packed;

        if ($new['rise_every'] === null) {
            $row->rise_on = null;
        } elseif (filled($data['rise_on'] ?? null)) {
            $row->rise_on = $data['rise_on'].'-01';
        } elseif ($moved || $row->rise_on === null) {
            $row->rise_on = self::firstRise($start, (int) $new['rise_every'], $row->exists ? $row->rents->last()?->from_month?->toDateString() : null);
        }
    }

    /**
     * The first rise that is still to come: the rent of the form is the rent of
     * now, so a round that was over before this month is not asked for again.
     */
    private static function firstRise(string $start, int $every, ?string $after): string
    {
        $month = CarbonImmutable::parse($after ?? $start)->startOfMonth();
        $now = CarbonImmutable::parse(RentSettings::today())->startOfMonth();

        do {
            $month = $month->addMonths($every);
        } while ($month->lessThan($now));

        return $month->toDateString();
    }

    /** What stood before HisabDali goes into the books once, as the start of the account. @param array<string, mixed> $data */
    private static function before(RentTenancy $tenancy, array $data, string $userId): void
    {
        $advance = (int) ($data['before_advance'] ?? 0);
        $due = (int) ($data['before_due'] ?? 0);

        if ($advance <= 0 && $due <= 0) {
            return;
        }

        self::canStart($tenancy) || throw self::no('books_there', [], $advance > 0 ? 'before_advance' : 'before_due');
        RentEntries::start($tenancy, max(0, $advance), max(0, $due), ['day' => RentSettings::today()], $userId);
    }

    /** What stood before is asked while the books hold nothing of this tenant. */
    public static function canStart(RentTenancy $tenancy): bool
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->whereIn('voucher_type', RentEntries::TYPES)->where('party_id', $tenancy->party_id)->where('asset_id', $tenancy->unit_id)->where('status', Voucher::POSTED)->doesntExist()
            && RentBooks::due($tenancy) === 0 && RentBooks::advance($tenancy) === 0;
    }

    /** @param array<string, mixed> $data */
    private static function sent(Business $business, array $data): ?RentAgreement
    {
        return isset($data['form_key']) ? self::query($business)->where('form_key', strtolower((string) $data['form_key']))->first() : null;
    }

    /** @return array{0: Business, 1: RentTenancy} the landlord locked, the tenancy as it is now */
    private static function fresh(RentTenancy $tenancy): array
    {
        $business = Business::query()->findOrFail($tenancy->business_id);
        RentSettings::lock($business);

        return [$business, RentTenancy::query()->withoutGlobalScope('business')->with(['unit.house', 'party'])->whereKey($tenancy->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function row(RentAgreement $agreement): RentAgreement
    {
        return RentAgreement::query()->withoutGlobalScope('business')->with(['rents', 'tenancy.unit.house'])->whereKey($agreement->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): RentException
    {
        return new RentException($reason, $values, $field, 'rent_agreements');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RentAgreement $row, array $meta = []): void
    {
        Audit::record('home.rent.agreement.'.$what, $row, summary: __('rent_agreements.audit.'.$what, ['unit' => $row->tenancy->unit->fullLabel()], 'bn'), meta: $meta, business: (string) $row->business_id);
    }
}
