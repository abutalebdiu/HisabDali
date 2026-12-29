<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Support\FieldRules;
use Illuminate\Support\Collection;

/**
 * M70.03, M71.03 "কে কে করেছেন": the rows of partials.people_fields (person,
 * step, share or an agreed sum) as entries of one piece of work. Those of
 * the same step share the quantity; who has a sum of his own gets that. Used
 * by the pages of a factory run, and by whatever paper a workshop has.
 * Added by hand (batch 42).
 */
final class Shared
{
    /** Rules for the field "people" of a form. @return array<string, list<mixed>> */
    public static function rules(string $field = 'people', bool $sums = false): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.WageSettings::get('makers_max')], $field.'.*' => ['array'], $field.'.*.id' => ['nullable', 'string', 'uuid'], $field.'.*.step' => ['nullable', 'string', 'max:40'],
            $field.'.*.share' => ['nullable', 'integer', 'min:1', 'max:'.WageSettings::get('share_max')],
            ...($sums ? [$field.'.*.sum' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.WageSettings::get('max_sum')]] : []),
        ];
    }

    /** Rows with a person. @param mixed $people the validated field @return list<array{id: string, step: ?string, share: int, paisa: ?int, blind: bool}> blind: the form had no box for a sum @throws WageException twice */
    public static function rows(mixed $people): array
    {
        $out = [];

        foreach (is_array($people) ? $people : [] as $p) {
            if (! is_array($p) || blank($p['id'] ?? null)) {
                continue;
            }

            $row = ['id' => strtolower((string) $p['id']), 'step' => Steps::clean($p['step'] ?? null), 'share' => max(1, (int) ($p['share'] ?? 1)), 'paisa' => filled($p['sum'] ?? null) ? Money::toPaisa((string) $p['sum']) : null, 'blind' => ! array_key_exists('sum', $p)];
            isset($out[$key = $row['id'].'|'.Steps::key($row['step'])]) && throw new WageException('twice', [], 'people');
            $out[$key] = $row;
        }

        return array_values($out);
    }

    /**
     * @param  array{type: string, id: string, day: string, operation_id?: ?string, item_id?: ?string, qty: string}  $work
     * @param  list<array{id: string, step: ?string, share: int, paisa: ?int}>  $rows  rows()
     * @return Collection<int, WorkEntry>
     *
     * @throws WageException reckoned, many, hr_off, person, qty, good, two_ways
     */
    public static function write(Business $business, string $trade, array $work, array $rows, string $userId): Collection
    {
        $entries = [];
        // Who sees no sums sends none: a sum that was agreed for the same person and step stays.
        $jobs = Entries::of($work['type'], [$work['id']])->where('kind', WorkEntry::JOB)->keyBy(fn (WorkEntry $e) => $e->party_id.'|'.Steps::key($e->step));
        $rows = array_map(fn (array $r) => ($r['blind'] ?? false) && ($job = $jobs[$r['id'].'|'.Steps::key($r['step'])] ?? null) !== null ? ['paisa' => $job->amount_paisa, 'job' => true] + $r : $r, $rows);
        $base = ['day' => $work['day'], 'operation_id' => $work['operation_id'] ?? null, 'item_id' => $work['item_id'] ?? null];

        foreach (collect($rows)->groupBy(fn (array $r) => Steps::key($r['step'])) as $some) {
            $pieces = $some->filter(fn (array $r) => ($r['paisa'] ?? 0) <= 0 && ! ($r['job'] ?? false));
            $parts = Entries::shares($work['qty'], $pieces->pluck('share', 'id')->all());

            foreach ($some as $r) {
                $entries[] = $base + ['party_id' => $r['id'], 'step' => $r['step'], 'share' => $r['share']] + (isset($parts[$r['id']]) ? ['kind' => WorkEntry::PIECE, 'qty' => $parts[$r['id']]] : ['kind' => WorkEntry::JOB, 'amount_paisa' => $r['paisa']]);
            }
        }

        return Entries::replace($business, $trade, $work['type'], $work['id'], $entries, $userId);
    }
}
