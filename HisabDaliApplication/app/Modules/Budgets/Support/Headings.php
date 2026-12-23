<?php

namespace App\Modules\Budgets\Support;

use App\Models\Account;
use App\Modules\CoreReports\Support\ExpenseReport;

/**
 * M23.07 The headings a budget can be about: accounts of type expense in the
 * section "running" of the expense report. So "all costs" of a budget is the
 * total of that report: the cost of goods sold, goods lost or counted short
 * and crop cost that went into stock are no spending somebody decides on in
 * a month. A heading with others under it stands for all of them. Added by
 * hand (batch 23).
 */
final class Headings
{
    /** @param array<string, array{id: string, code: string, bn: string, en: string, parent: ?string, offered: bool}> $rows */
    private function __construct(public readonly array $rows) {}

    public static function of(string $businessId): self
    {
        $rows = [];

        foreach (Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('account_type', 'expense')->orderBy('code')
            ->get(['id', 'code', 'name_bn', 'name_en', 'subtype', 'parent_id', 'status', 'is_hidden', 'is_category']) as $a) {
            if (ExpenseReport::sectionOf((string) $a->code, $a->subtype) === 'running') {
                $rows[(string) $a->id] = [
                    'id' => (string) $a->id, 'code' => (string) $a->code, 'bn' => (string) $a->name_bn, 'en' => (string) ($a->name_en ?: $a->name_bn),
                    'parent' => $a->parent_id === null ? null : (string) $a->parent_id,
                    // What the form shows without being asked: the headings a person can pick for an expense.
                    'offered' => $a->is_category && ! $a->is_hidden && $a->status === Account::ACTIVE,
                ];
            }
        }

        return new self($rows);
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->rows);
    }

    public function has(string $id): bool
    {
        return isset($this->rows[$id]);
    }

    public function name(?string $id, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $id === null ? __('budgets.all', [], $locale) : (string) ($this->rows[$id][$locale === 'en' ? 'en' : 'bn'] ?? '');
    }

    /** The heading and those above it, nearest first. @return list<string> */
    public function up(string $id): array
    {
        $out = [];

        while (isset($this->rows[$id]) && ! in_array($id, $out, true)) {
            $out[] = $id;
            $id = (string) $this->rows[$id]['parent'];
        }

        return $out;
    }

    /**
     * What each heading has with everything under it.
     *
     * @param  array<string, int>  $own  account id => paisa
     * @return array<string, int>
     */
    public function rolled(array $own): array
    {
        $out = [];

        foreach ($own as $id => $paisa) {
            foreach ($this->up((string) $id) as $up) {
                $out[$up] = ($out[$up] ?? 0) + $paisa;
            }
        }

        return $out;
    }

    /** Of these headings, the ones that stand under none of the others. @param list<string> $ids @return list<string> */
    public function tops(array $ids): array
    {
        return array_values(array_filter($ids, fn (string $id) => array_intersect(array_slice($this->up($id), 1), $ids) === []));
    }

    /** The nearest heading with a budget that covers this one (itself, or one above it). @param array<string, mixed> $lines keyed by heading */
    public function covering(string $id, array $lines): ?string
    {
        foreach ($this->up($id) as $up) {
            if (isset($lines[$up])) {
                return $up;
            }
        }

        return null;
    }
}
