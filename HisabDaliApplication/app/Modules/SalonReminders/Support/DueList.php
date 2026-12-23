<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonCustomers\Models\SalonCustomer;
use App\Modules\SalonCustomers\Support\Seen;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonServices\Models\SalonService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.06 "আজ কাকে জানাবেন": who has to be told what now, worked out from
 * the rules that are on and the visits, bills, packages and cards as they
 * are at this moment. The page and the job of the SMS read the same list, so
 * a visit that was moved or called off is told rightly or not at all. What
 * was told already (salon_reminders) is left out; besides visits that are
 * agreed a customer hears one thing in so many days. Added by hand
 * (batch 26).
 */
final class DueList
{
    /** Who has the most to lose comes first. */
    private const ORDER = [SalonReminder::MOVED, Rule::HOURS_BEFORE, Rule::DAY_BEFORE, Rule::PACKAGE_ENDING, Rule::CARD_ENDING, Rule::AFTER_SERVICE, Rule::NO_VISIT];

    /** @return Collection<int, DueItem> */
    public static function of(Business $business): Collection
    {
        $rules = ReminderRules::running($business);

        if ($rules->isEmpty()) {
            return collect();
        }

        $one = $rules->whereIn('kind', Rule::SINGLE)->keyBy('kind');
        $items = collect([
            ...self::visits($business, $one->get(Rule::DAY_BEFORE), $one->get(Rule::HOURS_BEFORE)),
            ...($one->has(Rule::PACKAGE_ENDING) ? self::packages($business, $one[Rule::PACKAGE_ENDING]) : []),
            ...($one->has(Rule::CARD_ENDING) ? self::cards($business, $one[Rule::CARD_ENDING]) : []),
            ...$rules->where('kind', Rule::AFTER_SERVICE)->sortBy(fn (Rule $r) => $r->service_id === null)->flatMap(fn (Rule $r) => self::afterService($business, $r)),
            ...($one->has(Rule::NO_VISIT) ? self::noVisit($business, $one[Rule::NO_VISIT]) : []),
        ]);

        return $items->isEmpty() ? $items : self::left($business, $items);
    }

    /** The visit is still there at the time the customer is about to be told. */
    public static function stands(DueItem $item): bool
    {
        return $item->appointmentId === null
            || Appointment::query()->withoutGlobalScope('business')->whereKey($item->appointmentId)->where('state', Appointment::PLANNED)->where('starts_at', $item->at)->where('starts_at', '>', now())->exists();
    }

    /**
     * Takes out what is told, keeps one thing for a customer and says why no
     * SMS goes.
     *
     * @param  Collection<int, DueItem>  $items
     * @return Collection<int, DueItem>
     */
    private static function left(Business $business, Collection $items): Collection
    {
        $told = self::rows($business)->whereIn('told_key', $items->map(fn (DueItem $i) => $i->key)->unique()->all())->pluck('state', 'told_key');
        $people = $items->map(fn (DueItem $i) => $i->party?->getKey())->filter()->unique()->values()->all();
        $heard = array_flip(self::heard($business, $people));
        $agreed = SalonCustomer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $people)->whereNotNull('sms_agreed_at')->pluck('party_id')->flip();
        $on = (int) ReminderSettings::of($business)['sms'] === 1;
        $one = [];

        return $items
            // An SMS that did not go out leaves the customer in the list, for a call.
            ->filter(fn (DueItem $i) => ! isset($told[$i->key]) || $told[$i->key] === SalonReminder::FAILED)
            ->filter(fn (DueItem $i) => $i->isBooking() || ! isset($heard[$i->party?->getKey()]))
            ->sortBy(fn (DueItem $i) => [array_search($i->kind, self::ORDER, true), $i->at?->getTimestamp() ?? 0, $i->name])
            ->filter(function (DueItem $i) use (&$one) {
                // The one who comes tomorrow and whose card ends hears both; two things that are no visit are told one after the other.
                $who = $i->isBooking() ? 'visit:'.$i->appointmentId : 'party:'.$i->party?->getKey();

                return isset($one[$who]) ? false : $one[$who] = true;
            })
            ->each(fn (DueItem $i) => $i->noSms = match (true) {
                ! $on => 'off',
                $i->rule === null || ! $i->rule->by_sms => 'rule',
                $i->party === null => 'nobody',
                $i->mobile === null => 'no_mobile',
                (bool) $i->party->sms_opt_out => 'opted_out',
                ! isset($agreed[$i->party->getKey()]) => 'not_agreed',
                isset($told[$i->key]) => 'failed',
                default => null,
            })
            ->values();
    }

    /** Customers who heard something else than a booking in the last days. @param list<string> $partyIds @return list<string> */
    public static function heard(Business $business, array $partyIds): array
    {
        return $partyIds === [] ? [] : self::rows($business)->whereIn('party_id', $partyIds)->whereNotIn('kind', SalonReminder::BOOKING_KINDS)
            ->whereIn('state', [SalonReminder::TOLD, SalonReminder::SENT, SalonReminder::SENDING])
            ->where('day', '>', ReminderSettings::now()->subDays((int) ReminderSettings::get('gap_days'))->toDateString())->distinct()->pluck('party_id')->all();
    }

    /** @return list<DueItem> */
    private static function visits(Business $business, ?Rule $day, ?Rule $hours): array
    {
        if ($day === null && $hours === null) {
            return [];
        }

        $now = ReminderSettings::now();
        $tomorrow = $now->addDay()->toDateString();
        // Told once and still ahead, whenever that is: it may have been moved.
        $told = self::rows($business)->whereNotNull('appointment_id')->whereIn('state', [SalonReminder::TOLD, SalonReminder::SENT])->whereIn('kind', SalonReminder::BOOKING_KINDS)
            ->whereIn('appointment_id', Appointment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', Appointment::PLANNED)->where('starts_at', '>', now())->select('id'))
            ->orderBy('created_at')->orderBy('id')->get()->groupBy('appointment_id');
        $visits = Appointment::query()->withoutGlobalScope('business')->with(['party', 'lines.service.item'])->where('business_id', $business->getKey())->where('state', Appointment::PLANNED)->where('starts_at', '>', now())
            ->where(fn (Builder $q) => $q->where('day', '<=', $tomorrow)->orWhereIn('id', $told->keys()->all()))->orderBy('starts_at')->limit(500)->get();
        $items = [];

        foreach ($visits as $visit) {
            $before = $told->get($visit->id);
            $start = CarbonImmutable::instance($visit->starts_at);
            $make = fn (string $kind, ?Rule $rule) => self::ofVisit($visit, $kind, $rule, $start, ReminderSettings::locale($business));

            if ($before !== null && ! $before->last()->about_at?->equalTo($start)) {
                // By SMS only when the first one was an SMS too.
                $items[] = $make(SalonReminder::MOVED, $before->contains('state', SalonReminder::SENT) ? ($day ?? $hours) : null);

                continue;
            }

            // Who booked a moment ago knows it.
            if ($visit->created_at?->gt(now()->subHours((int) ReminderSettings::get('fresh_hours')))) {
                continue;
            }

            if ($hours !== null && now()->gte($start->subHours($hours->n)) && $visit->dayText() === $now->toDateString()) {
                $items[] = $make(Rule::HOURS_BEFORE, $hours);
            } elseif ($day !== null && $visit->dayText() === $tomorrow && $before === null) {
                $items[] = $make(Rule::DAY_BEFORE, $day);
            }
        }

        return array_values(array_filter($items));
    }

    private static function ofVisit(Appointment $visit, string $kind, ?Rule $rule, CarbonImmutable $start, string $locale): ?DueItem
    {
        $mobile = $visit->party?->mobile ?: $visit->mobile;

        // Nobody can be told without a name and a number.
        if (blank($visit->customer_name) && blank($mobile)) {
            return null;
        }

        return new DueItem($kind, $rule, $kind.':'.$visit->id.':'.$start->getTimestamp(), $visit->party?->name ?? $visit->name(),
            ['name' => $visit->party?->name ?? $visit->name(), 'service' => $visit->lines->map(fn ($l) => $l->service?->label($locale))->filter()->unique()->implode(', '), 'date' => $start, 'time' => $start],
            $visit->party, filled($mobile) ? (string) $mobile : null, $visit->id, $start);
    }

    /** @return list<DueItem> */
    private static function packages(Business $business, Rule $rule): array
    {
        $rows = DB::table('salon_packages as p')->join('salon_package_lines as l', 'l.package_id', '=', 'p.id')->where('p.business_id', $business->getKey())->where('p.state', 'running')
            ->whereBetween('p.ends_on', [ReminderSettings::today(), ReminderSettings::now()->addDays($rule->n)->toDateString()])
            ->groupBy('p.id', 'p.party_id', 'p.name', 'p.name_en', 'p.ends_on')->havingRaw('SUM(l.uses - l.used - l.gone) > 0')->orderBy('p.ends_on')->orderBy('p.id')
            ->selectRaw('p.id, p.party_id, p.name, p.name_en, p.ends_on, SUM(l.uses - l.used - l.gone) as uses_left')->get();
        $people = self::people($business, $rows->pluck('party_id')->all());
        $english = ReminderSettings::locale($business) === 'en';

        return self::make($rows, $people, $rule, fn (object $r) => 'package:'.$r->id.':'.$r->ends_on, fn (object $r) => [
            'package' => $english && filled($r->name_en) ? $r->name_en : $r->name, 'date' => CarbonImmutable::parse($r->ends_on, 'Asia/Dhaka'), 'left' => (int) $r->uses_left]);
    }

    /** @return list<DueItem> */
    private static function cards(Business $business, Rule $rule): array
    {
        // A card that was renewed ends with its last time.
        $rows = DB::table('salon_cards as c')->join('salon_card_terms as t', fn ($j) => $j->on('t.card_id', '=', 'c.id')->where('t.state', 'running'))->where('c.business_id', $business->getKey())->where('c.state', 'open')
            ->groupBy('c.id', 'c.party_id')->havingRaw('MAX(t.ends_on) BETWEEN ? AND ?', [ReminderSettings::today(), ReminderSettings::now()->addDays($rule->n)->toDateString()])
            ->selectRaw('c.id, c.party_id, MAX(t.ends_on) as ends_on')->orderBy('ends_on')->orderBy('c.id')->get();
        $people = self::people($business, $rows->pluck('party_id')->all());

        return self::make($rows, $people, $rule, fn (object $r) => 'card:'.$r->id.':'.$r->ends_on, fn (object $r) => ['date' => CarbonImmutable::parse($r->ends_on, 'Asia/Dhaka')]);
    }

    /** @return list<DueItem> */
    private static function afterService(Business $business, Rule $rule): array
    {
        $rows = self::lapsed($business, Seen::lastOfService($business, $rule->service_id), $rule, (int) ReminderSettings::get('late_days.after_service'));
        $people = self::people($business, $rows->pluck('party_id')->all());
        $locale = ReminderSettings::locale($business);
        $names = SalonService::query()->withoutGlobalScope('business')->with('item')->whereIn('id', $rows->pluck('service_id')->unique()->all())->get()->keyBy('id');

        return self::make($rows, $people, $rule, fn (object $r) => 'after:'.($rule->service_id ?? 'any').':'.$r->party_id.':'.$r->last_day,
            fn (object $r) => ['service' => $names->get($r->service_id)?->label($locale) ?? '', 'days' => self::since($r->last_day)]);
    }

    /** @return list<DueItem> */
    private static function noVisit(Business $business, Rule $rule): array
    {
        $rows = self::lapsed($business, Seen::lastVisit($business), $rule, (int) ReminderSettings::get('late_days.no_visit'));

        return self::make($rows, self::people($business, $rows->pluck('party_id')->all()), $rule, fn (object $r) => 'away:'.$r->party_id.':'.$r->last_day, fn (object $r) => ['days' => self::since($r->last_day)]);
    }

    /** Those whose last day is n days ago, or a little longer, and who have no visit ahead. @return Collection<int, object> */
    private static function lapsed(Business $business, \Illuminate\Database\Query\Builder $last, Rule $rule, int $late): Collection
    {
        $now = ReminderSettings::now();

        return DB::query()->fromSub($last, 's')->whereBetween('last_day', [$now->subDays($rule->n + $late)->toDateString(), $now->subDays($rule->n)->toDateString()])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('appointments')->where('appointments.business_id', $business->getKey())->whereColumn('appointments.party_id', 's.party_id')->whereIn('appointments.state', Appointment::OPEN))
            ->orderByDesc('last_day')->orderBy('party_id')->limit(500)->get();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  Collection<string, Party>  $people
     * @return list<DueItem>
     */
    private static function make(Collection $rows, Collection $people, Rule $rule, \Closure $key, \Closure $values): array
    {
        $items = [];

        foreach ($rows as $row) {
            if (($party = $people->get($row->party_id)) !== null) {
                $items[] = new DueItem($rule->kind, $rule, $key($row), $party->name, ['name' => $party->name] + $values($row), $party, filled($party->mobile) ? (string) $party->mobile : null);
            }
        }

        return $items;
    }

    /** @param list<string> $ids @return Collection<string, Party> those still in the list of the business */
    private static function people(Business $business, array $ids): Collection
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereIn('id', array_unique($ids))->get()->keyBy('id');
    }

    private static function since(string $day): int
    {
        return (int) CarbonImmutable::parse($day, 'Asia/Dhaka')->diffInDays(ReminderSettings::now()->startOfDay());
    }

    /** @return Builder<SalonReminder> */
    private static function rows(Business $business): Builder
    {
        return SalonReminder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
