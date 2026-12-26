<?php

namespace App\Modules\DairyBreeding\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M58.03 The only writer of dairy_breedings: heat, service, check, dry off,
 * calving, a calf that was lost.
 *
 *  - A round begins with a heat or a service; a new one closes a service
 *    nobody had checked ("empty"), since she came in heat again.
 *  - The service and the birth are records of the animal (Records::write), so
 *    a cost of the service is in the books; calves are animals (Cows::calf).
 *  - undo() takes back the last step only, with all it had done; the page of
 *    the engine refuses to cancel such a record (holds()).
 *  - Its days are schedules of type dairy_breeding (M41.03) and one notice
 *    each (BreedingNews): sync() brings them in line, whatever happened.
 *  - Lock order: the business (only where a calf is added), then the cow.
 *
 * Added by hand (batch 35).
 */
final class Breeding
{
    public const TYPE = 'dairy_breeding';

    /** Fields a step may change, kept so that it can be taken back. */
    private const FIELDS = ['heat_on', 'served_on', 'way', 'semen', 'by_whom', 'livestock_record_id', 'checked_on', 'result', 'result_on', 'expected_on', 'dry_on', 'dried_on', 'calving_record_id', 'calves', 'note'];

    // ------------------------------------------------------------------ reads

    /**
     * How she stands: open (heat seen, empty, lost or calved), served (nobody
     * knows yet), pregnant, dry (pregnant and her milk is stopped), none
     * (nothing written). due: the calving, the day to check, or the next heat.
     *
     * @return array{state: 'open'|'served'|'pregnant'|'dry'|'none', since: ?string, due: ?string, served_on: ?string}
     */
    public static function state(LivestockUnit $cow): array
    {
        return self::stateOf(self::latest($cow), $cow);
    }

    /** The same for all animals of a farm that have something written, by unit id, in two queries. @return array<string, array{state: string, since: ?string, due: ?string, served_on: ?string}> */
    public static function states(Business $b): array
    {
        return self::latestOf($b)->map(fn (DairyBreeding $r) => self::stateOf($r, $r->cow))->all();
    }

    /** The round that runs or ran last. */
    public static function latest(LivestockUnit $cow): ?DairyBreeding
    {
        return DairyBreeding::query()->withoutGlobalScope('business')->where('livestock_unit_id', $cow->getKey())->orderByDesc('turn')->first();
    }

    /** The last round of each animal of the farm, with cow.asset and cow.dairy. @return Collection<string, DairyBreeding> by unit id */
    public static function latestOf(Business $b): Collection
    {
        return DairyBreeding::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->whereRaw('turn = (select max(x.turn) from dairy_breedings x where x.livestock_unit_id = dairy_breedings.livestock_unit_id)')->with(['cow.asset', 'cow.dairy'])->get()->keyBy(fn (DairyBreeding $r) => (string) $r->livestock_unit_id);
    }

    /** All rounds of one, the latest first, with the records. @return Collection<int, DairyBreeding> */
    public static function rounds(LivestockUnit $cow): Collection
    {
        return DairyBreeding::query()->withoutGlobalScope('business')->where('livestock_unit_id', $cow->getKey())->with(['record.voucher', 'birth'])->orderByDesc('turn')->get();
    }

    /** May these pages write for this animal? */
    public static function fits(LivestockUnit $cow): bool
    {
        return $cow->isAnimal() && $cow->sex !== 'male' && in_array($cow->kind, (array) BreedingSettings::get('kinds'), true);
    }

    /**
     * Days that come next, the nearest first: heat (watch her), check, dry,
     * calving. leads = days before it on which a notice goes out.
     *
     * @return list<array{step: string, on: string, leads: list<int>}>
     */
    public static function days(DairyBreeding $row, LivestockUnit $cow): array
    {
        $out = [];
        $knows = BreedingSettings::knows($cow);
        $watch = (int) BreedingSettings::get('heat_days') - (int) BreedingSettings::get('heat_from');
        $seen = $row->result !== DairyBreeding::OPEN ? null : ($row->served_on ?? $row->heat_on);

        if ($knows && $seen !== null) {
            $out[] = ['step' => 'heat', 'on' => BreedingSettings::after($seen->toDateString(), (int) BreedingSettings::get('heat_days')), 'leads' => [$watch]];
            $row->served_on === null || $out[] = ['step' => 'check', 'on' => BreedingSettings::after($row->served_on->toDateString(), (int) BreedingSettings::get('check_days')), 'leads' => [0]];
        }
        if ($row->isPregnant()) {
            // Only a cow that gives milk has any to stop.
            $row->dry_on !== null && $row->dried_on === null && Cows::group($cow) === 'milking' && $out[] = ['step' => 'dry', 'on' => $row->dry_on->toDateString(), 'leads' => [1]];
            $row->expected_on !== null && $out[] = ['step' => 'calving', 'on' => $row->expected_on->toDateString(), 'leads' => array_values(array_map(intval(...), (array) BreedingSettings::get('news_days')))];
        }

        usort($out, fn (array $a, array $b) => $a['on'] <=> $b['on']);

        return $out;
    }

    /** Is this record a service or a calving that stands on a round? For Records::cancel(). */
    public static function holds(string $recordId): bool
    {
        return DairyBreeding::query()->withoutGlobalScope('business')->where(fn ($q) => $q->where('livestock_record_id', $recordId)->orWhere('calving_record_id', $recordId))->exists();
    }

    // ------------------------------------------------------------------ steps

    /** She was seen in heat. $data: form_key, on, note. @param array<string, mixed> $data @throws BreedingException */
    public static function heat(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'heat', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data, $userId) {
            $last?->isPregnant() && throw new BreedingException('pregnant');

            return self::begin($u, $last, 'heat', $data, $userId, ['heat_on' => $data['on'], 'note' => $data['note'] ?? null]);
        });
    }

    /**
     * She was served. $data: form_key, on, way (ai|bull), semen, by_whom,
     * note, and the cost as Records::write() takes it (source none or bought,
     * cost_paisa, pay, party_id, payment_account_id).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BreedingException and those of Livestock and Vouchers
     */
    public static function serve(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'serve', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data, $userId) {
            $last?->isPregnant() && throw new BreedingException('pregnant');
            // The heat of these days belongs to this service.
            $same = $last?->onlyHeat() && BreedingSettings::between($last->heat_on->toDateString(), (string) $data['on']) <= 3;
            $record = Records::write($u, null, 'breeding', [
                'form_key' => self::recordKey($u, (string) $data['form_key']), 'done_on' => $data['on'], 'name' => $data['semen'] ?? null, 'by_whom' => $data['by_whom'] ?? null, 'note' => $data['note'] ?? null, 'source' => $data['source'] ?? 'none', 'cost_paisa' => $data['cost_paisa'] ?? null,
                'pay' => $data['pay'] ?? 'now', 'party_id' => $data['party_id'] ?? null, 'payment_account_id' => $data['payment_account_id'] ?? null, 'qty' => 1, 'unit' => 'piece',
            ], $userId);
            $set = ['served_on' => $data['on'], 'way' => $data['way'], 'semen' => $data['semen'] ?? null, 'by_whom' => $data['by_whom'] ?? null, 'livestock_record_id' => (string) $record->getKey(), 'note' => ($data['note'] ?? null) ?: ($same ? $last->note : null)];

            return $same ? self::apply($last, 'serve', $data, $set) : self::begin($u, $last, 'serve', $data, $userId, $set);
        });
    }

    /** She carries a calf already, and nobody wrote the service here. $data: form_key, on (the day it is said for), expected_on, served_on. @param array<string, mixed> $data @throws BreedingException */
    public static function known(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'known', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data, $userId) {
            $last?->isPregnant() && throw new BreedingException('pregnant');
            $served = ($data['served_on'] ?? null) ?: null;
            $served !== null && $served > $data['on'] && throw new BreedingException('served_later', [], 'served_on');

            return self::begin($u, $last, 'known', $data, $userId, ['served_on' => $served, 'checked_on' => $data['on'], 'result' => DairyBreeding::PREGNANT, 'note' => $data['note'] ?? null] + self::expected($u, $served, $data));
        });
    }

    /** The check. $data: form_key, on, yes (bool), expected_on (typed, else worked out for a cow). @param array<string, mixed> $data @throws BreedingException */
    public static function check(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'check', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data) {
            $last?->waits() || throw new BreedingException('not_served');

            return self::apply($last, 'check', $data, empty($data['yes']) ? ['checked_on' => $data['on'], 'result' => DairyBreeding::EMPTY, 'result_on' => $data['on']]
                : ['checked_on' => $data['on'], 'result' => DairyBreeding::PREGNANT] + self::expected($u, $last->served_on->toDateString(), $data));
        });
    }

    /** Other days than those worked out: the vet or the farmer knows better. $data: form_key, expected_on, dry_on. @param array<string, mixed> $data @throws BreedingException */
    public static function setDays(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'days', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data) {
            $last?->isPregnant() || throw new BreedingException('not_pregnant');
            [$expected, $dry] = [($data['expected_on'] ?? null) ?: null, ($data['dry_on'] ?? null) ?: null];
            $expected !== null && $dry !== null && $dry >= $expected && throw new BreedingException('dry_after', [], 'dry_on');

            return self::apply($last, 'days', $data, ['expected_on' => $expected, 'dry_on' => $dry]);
        });
    }

    /** Her milk was stopped. $data: form_key, on. @param array<string, mixed> $data @throws BreedingException and those of DairyCows */
    public static function dryOff(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'dry', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data, $userId) {
            $last?->isPregnant() || throw new BreedingException('not_pregnant');
            $last->dried_on !== null && throw new BreedingException('dried');
            in_array(Cows::group($u), ['milking', 'dry'], true) || throw new BreedingException('no_milk');
            $row = self::apply($last, 'dry', $data, ['dried_on' => $data['on']], ['cow' => Cows::state($u)]);
            Cows::dry($u, (string) $data['on'], $userId);

            return $row;
        });
    }

    /** The calf was lost before its time. $data: form_key, on, note. @param array<string, mixed> $data @throws BreedingException */
    public static function lost(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'lost', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data) {
            $last?->isPregnant() || $last?->waits() || throw new BreedingException('not_pregnant');

            return self::apply($last, 'lost', $data, ['result' => DairyBreeding::LOST, 'result_on' => $data['on'], 'note' => ($data['note'] ?? null) ?: $last->note]);
        });
    }

    /**
     * She calved. $data: form_key, on, note, calves: one or two rows of
     * alive (bool), sex, name, tag. A round is made when none was running.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BreedingException calves; and those of Livestock and DairyCows
     */
    public static function calve(LivestockUnit $cow, array $data, ?string $userId): DairyBreeding
    {
        return self::step($cow, 'calve', $data, $userId, function (LivestockUnit $u, ?DairyBreeding $last) use ($data, $userId) {
            $calves = array_values((array) ($data['calves'] ?? []));
            $calves === [] && throw new BreedingException('calves', [], 'calves');
            $alive = array_values(array_filter($calves, fn (array $c) => ! empty($c['alive'])));
            $before = Cows::state($u);
            $key = self::recordKey($u, (string) $data['form_key']);
            $birth = Records::write($u, null, 'birth', ['form_key' => $key, 'done_on' => $data['on'], 'heads' => count($alive), 'dead_born' => count($calves) - count($alive), 'note' => $data['note'] ?? null], $userId);
            $ids = [];

            foreach ($alive as $i => $calf) {
                // Each calf its own key out of the one of the form, the same when the form comes twice.
                $ids[] = (string) Cows::calf($u, array_intersect_key($calf, array_flip(['sex', 'name', 'tag', 'colour', 'birth_kg'])) + [
                    'form_key' => (string) \Ramsey\Uuid\Uuid::uuid5($key, 'calf-'.$i), 'born_on' => $data['on'], 'father' => $last !== null && ($last->isPregnant() || $last->waits()) ? $last->semen : null,
                ], $userId)->getKey();
            }

            // Without a living calf she gives milk all the same.
            $alive === [] && Cows::inMilk($u, (string) $data['on'], $userId);
            $set = ['result' => DairyBreeding::CALVED, 'result_on' => $data['on'], 'calving_record_id' => (string) $birth->getKey(), 'calves' => $ids];
            $runs = $last !== null && ($last->isPregnant() || $last->waits());

            return $runs ? self::apply($last, 'calve', $data, $set + ['note' => ($data['note'] ?? null) ?: $last->note], ['cow' => $before]) : self::begin($u, $last, 'calve', $data, $userId, $set + ['note' => $data['note'] ?? null], ['cow' => $before]);
        });
    }

    /**
     * The last step was written wrongly: the cow, her calf, the record and
     * its money stand as before.
     *
     * @throws BreedingException nothing; and those of Livestock, DairyCows and Vouchers
     */
    public static function undo(LivestockUnit $cow, string $reason, ?string $userId): DairyBreeding
    {
        return DB::transaction(function () use ($cow, $reason, $userId) {
            Business::query()->whereKey($cow->business_id)->lockForUpdate()->first();
            $u = self::lock($cow);
            $row = self::latest($u) ?? throw new BreedingException('nothing', [], 'reason');
            $steps = $row->steps;
            $last = array_pop($steps) ?? throw new BreedingException('nothing', [], 'reason');
            [$record, $birth, $calves] = [$row->record, $row->birth, $row->calves];
            $row->forceFill($last['was'] + ['steps' => $steps])->save();

            if ($last['step'] === 'calve') {
                foreach (LivestockUnit::query()->withoutGlobalScope('business')->whereIn('id', $calves)->get()->sortByDesc(fn ($c) => array_search((string) $c->getKey(), $calves, true)) as $calf) {
                    Cows::undoCalf($calf, $reason, $userId);
                }

                $birth === null || $birth->isCancelled() || Records::cancel($birth, $reason, $userId);
            }
            if ($last['step'] === 'serve') {
                $record === null || $record->isCancelled() || Records::cancel($record, $reason, $userId);
            }

            isset($last['cow']) && Cows::restore($u, $last['cow'], $userId);
            Audit::record('agri.livestock.breeding.undone', $row->setRelation('cow', $u), summary: (string) __('dairy_breeding.audit.undone', ['who' => $u->label(), 'what' => __('dairy_breeding.steps.'.$last['step'], [], 'bn')], 'bn'), meta: ['step' => $last['step'], 'reason' => $reason], business: (string) $u->business_id);

            // The step had begun the round: it goes, and the one before stands open again.
            if ($steps === []) {
                self::sync($row, $u, false);
                $row->delete();
                $before = self::latest($u);

                if ($before !== null && $before->lastStep() === 'again') {
                    $old = $before->steps;
                    $before->forceFill(array_pop($old)['was'] + ['steps' => $old])->save();
                }

                $row = $before ?? $row;
            }

            $row->exists && self::sync($row, $u->load('dairy'));

            return $row;
        });
    }

    /** The animal went or came back: its days rest or come back. For Livestock\Support\Care. */
    public static function refresh(LivestockUnit|LivestockBatch $of): void
    {
        if ($of instanceof LivestockUnit && $of->isAnimal() && ($row = self::latest($of)) !== null) {
            self::sync($row, $of);
        }
    }

    // ------------------------------------------------------------------ inside

    /** Lock, the same form once, the order of days; then the step, its audit line and its schedules. @param array<string, mixed> $data */
    private static function step(LivestockUnit $cow, string $step, array $data, ?string $userId, Closure $do): DairyBreeding
    {
        return DB::transaction(function () use ($cow, $step, $data, $do) {
            $step === 'calve' && Business::query()->whereKey($cow->business_id)->lockForUpdate()->first();
            $u = self::lock($cow);
            $last = self::latest($u);

            $again = DairyBreeding::query()->withoutGlobalScope('business')->where('livestock_unit_id', $u->getKey())->whereJsonContains('steps', [['key' => (string) $data['form_key']]])->first();

            if ($again !== null) {
                return $again;
            }

            self::fits($u) || throw new BreedingException('not_cow');
            Heads::of($u)->alive > 0 || throw new BreedingException('gone');
            $day = $data['on'] ?? null;

            if ($day !== null && $day > BreedingSettings::today()) {
                throw new BreedingException('future', [], 'on');
            }
            if ($day !== null && $last?->lastDay() !== null && $day < $last->lastDay()) {
                throw new BreedingException('before_last', ['day' => Display::date(CarbonImmutable::parse($last->lastDay()))], 'on');
            }

            /** @var DairyBreeding $row */
            $row = $do($u, $last);
            $row->setRelation('cow', $u);
            Audit::record('agri.livestock.breeding.'.$step, $row, summary: (string) __('dairy_breeding.audit.step', ['who' => $u->label(), 'what' => __('dairy_breeding.steps.'.$step, [], 'bn')], 'bn'), meta: array_filter(['day' => $day, 'result' => $row->result, 'expected_on' => $row->expected_on?->toDateString()]), business: (string) $u->business_id);
            self::sync($row, $u);

            return $row;
        });
    }

    /** The key of the form, or a new one when that step was taken back before: the record of then is cancelled and must not stand for this one. */
    private static function recordKey(LivestockUnit $u, string $key): string
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $u->business_id)->where('form_key', $key)->exists() ? (string) Str::uuid() : $key;
    }

    private static function lock(LivestockUnit $cow): LivestockUnit
    {
        return Heads::lock($cow)->load(['asset', 'dairy']);
    }

    /** A new round; a service nobody had checked is closed by it. @param array<string, mixed> $data @param array<string, mixed> $set @param array<string, mixed> $more */
    private static function begin(LivestockUnit $u, ?DairyBreeding $last, string $step, array $data, ?string $userId, array $set, array $more = []): DairyBreeding
    {
        if ($last !== null && $last->result === DairyBreeding::OPEN) {
            self::apply($last, 'again', ['form_key' => null], ['result' => DairyBreeding::EMPTY, 'result_on' => $data['on']]);
            self::sync($last, $u);
        }

        $row = new DairyBreeding;
        $row->forceFill(['business_id' => $u->business_id, 'livestock_unit_id' => $u->getKey(), 'turn' => (int) $last?->turn + 1, 'created_by' => $userId]);

        return self::apply($row, $step, $data, $set, $more);
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $set @param array<string, mixed> $more */
    private static function apply(DairyBreeding $row, string $step, array $data, array $set, array $more = []): DairyBreeding
    {
        $was = [];

        foreach (self::FIELDS as $field) {
            $value = $row->{$field};
            $was[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        $row->forceFill($set + ['steps' => [...$row->steps, ['step' => $step, 'key' => $data['form_key'], 'on' => $data['on'] ?? null, 'was' => $was] + $more]])->save();

        return $row;
    }

    /** Day of the calving and of stopping the milk: typed, or worked out for a cow. @param array<string, mixed> $data @return array{expected_on: ?string, dry_on: ?string} */
    private static function expected(LivestockUnit $u, ?string $served, array $data): array
    {
        $on = ($data['expected_on'] ?? null) ?: ($served !== null && BreedingSettings::knows($u) ? BreedingSettings::after($served, (int) BreedingSettings::get('due_days')) : null);

        if ($on !== null && $on <= ($served ?? '')) {
            throw new BreedingException('expected_before', [], 'expected_on');
        }

        // The day to stop the milk is a custom of cows; for a buffalo he types it.
        return ['expected_on' => $on, 'dry_on' => $on !== null && BreedingSettings::knows($u) ? BreedingSettings::after($on, -(int) BreedingSettings::get('dry_days')) : null];
    }

    /** @return array{state: string, since: ?string, due: ?string, served_on: ?string} */
    private static function stateOf(?DairyBreeding $row, LivestockUnit $cow): array
    {
        $served = $row !== null && ($row->waits() || $row->isPregnant()) ? $row->served_on?->toDateString() : null;
        $knows = BreedingSettings::knows($cow);
        $said = fn (string $state, mixed $since, ?string $due) => ['state' => $state, 'since' => $since?->toDateString(), 'due' => $due, 'served_on' => $served];

        if ($row === null || $cow->sex === 'male') {
            return ['state' => 'none', 'since' => null, 'due' => null, 'served_on' => null];
        }
        if ($row->isPregnant()) {
            // Stopped here, or said so on the page of the cow.
            $dry = $row->dried_on !== null || Cows::group($cow) === 'dry';

            return $said($dry ? 'dry' : 'pregnant', $dry ? ($row->dried_on ?? $cow->dairy?->dry_since) : ($row->served_on ?? $row->checked_on), $row->expected_on?->toDateString());
        }
        if ($row->waits()) {
            return $said('served', $row->served_on, $knows ? BreedingSettings::after($served, (int) BreedingSettings::get('check_days')) : null);
        }
        if ($row->onlyHeat()) {
            $next = $knows ? BreedingSettings::after($row->heat_on->toDateString(), (int) BreedingSettings::get('heat_days')) : null;
            $past = $next !== null && BreedingSettings::between($next, BreedingSettings::today()) > (int) BreedingSettings::get('heat_to') - (int) BreedingSettings::get('heat_days');

            return $said('open', $row->heat_on, $past ? null : $next);
        }

        return $said('open', $row->result_on, null);
    }

    /** The schedules of a round in line with it. */
    private static function sync(DairyBreeding $row, LivestockUnit $cow, bool $there = true): void
    {
        $there = $there && $row->exists && Heads::of($cow)->alive > 0;
        $wanted = $there ? array_column(self::days($row, $cow), null, 'step') : [];
        $done = ['check' => $row->checked_on, 'dry' => $row->dried_on, 'calving' => $row->result === DairyBreeding::CALVED ? $row->result_on : null, 'heat' => null];
        $ids = (array) $row->schedules;
        $dates = fn (string $id) => DB::table('schedule_occurrences')->where('schedule_id', $id);
        $open = [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED];

        foreach (array_keys($done) as $step) {
            $schedule = isset($ids[$step]) ? Schedule::query()->withoutGlobalScope('business')->find($ids[$step]) : null;
            $day = $wanted[$step]['on'] ?? null;

            if ($schedule === null && $day === null) {
                continue;
            }

            $schedule ??= (new Schedule)->forceFill(['created_by' => $row->created_by]);
            $day ??= $schedule->starts_on->toDateString();
            $runs = isset($wanted[$step]);
            $schedule->forceFill([
                'business_id' => $row->business_id, 'schedule_type' => self::TYPE, 'title' => mb_substr((string) __('dairy_breeding.days.'.$step, [], 'bn'), 0, 120), 'asset_id' => $cow->asset_id, 'rule' => ['freq' => 'once'], 'starts_on' => $day,
                'remind_before_days' => $runs ? max($wanted[$step]['leads']) : $schedule->remind_before_days, 'attributes' => ['livestock_unit_id' => (string) $cow->getKey(), 'step' => $step, 'generate_from' => $day],
                'status' => $runs ? Schedule::ACTIVE : ($done[$step] !== null && $there ? Schedule::COMPLETED : Schedule::CANCELLED),
            ])->save();
            $id = (string) $schedule->getKey();
            $ids[$step] = $id;

            if ($runs) {
                $dates($id)->where('due_on', '!=', $day)->delete();
                $dates($id)->where('due_on', $day)->whereNotIn('status', $open)->update(['status' => ScheduleEngine::reopenStatus($day), 'done_on' => null, 'updated_at' => now()]);
                ScheduleEngine::generate($schedule);

                continue;
            }

            $done[$step] !== null && $there ? $dates($id)->whereIn('status', $open)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $done[$step]->toDateString(), 'updated_at' => now()]) : $dates($id)->whereIn('status', $open)->delete();
            ScheduleEngine::refreshNextDue($schedule);
        }

        $row->exists && $ids !== (array) $row->schedules && $row->forceFill(['schedules' => $ids])->save();
    }
}
