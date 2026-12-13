<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\AccountHeads\Models\DefaultHead;
use App\Support\Audit\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * M04.06 / M13.01 Sets up a business's books from its business type:
 *
 *     BusinessBooks::setUp($business);   // number of accounts added
 *
 * The template of the type (ChartTemplates::templateFor) gives every
 * account: the structural and system accounts always come from the code
 * template; the headings (খাত) that are not system accounts come from the
 * admin's default headings (default_heads table, AccountHeads module) when
 * the admin has any for this template, else from the code template.
 *
 * Safe to run again: it only inserts template accounts whose code the
 * business does not have, and never renames or archives anything
 * (FR-M04.06-04). Nothing is posted; new accounts start at ৳০.০০.
 *
 * Not wired into business creation yet: App\Support\Business\BusinessSetup
 * should call setUp() inside its transaction (FR-M02.01-03); see the batch
 * report. Until then the seeder and the tests call it.
 */
class BusinessBooks
{
    public static function setUp(Business $business, ?string $templateKey = null): int
    {
        $key = $templateKey ?? ChartTemplates::templateFor($business->type);
        $rows = self::templateRows($key);

        return DB::transaction(function () use ($business, $key, $rows) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            $have = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('id', 'code')->all();
            $added = 0;

            foreach ($rows as $row) {
                if (isset($have[$row['code']])) {
                    continue;
                }

                $account = self::make($business, $key, $row, $row['parent_code'] !== null ? ($have[$row['parent_code']] ?? null) : null);
                $have[$row['code']] = $account->getKey();
                $added++;
            }

            if ($added > 0) {
                // FR-M04.06-03: the template used is recorded (version 1 until versioned templates exist).
                Audit::record('core.ledger.account.created', $business,
                    summary: __('ledger.audit.books_set_up', ['count' => $added, 'template' => $key], 'bn'),
                    meta: ['source' => 'template', 'template' => $key, 'version' => 1, 'added' => $added],
                    business: $business);
            }

            return $added;
        });
    }

    /**
     * The rows a business of this template gets: code template accounts,
     * with the non-system headings replaced by the admin's active default
     * headings when the admin keeps any for this template.
     *
     * @return list<array<string, mixed>>
     */
    public static function templateRows(string $key): array
    {
        $rows = ChartTemplates::accounts($key);
        $heads = self::adminHeads($key);

        if ($heads === null) {
            return $rows;
        }

        $rows = array_values(array_filter($rows, fn (array $r) => ! $r['is_category'] || $r['is_system']));
        $codes = array_column($rows, 'code');

        foreach ($heads as $head) {
            if (in_array($head->code, $codes, true)) {
                continue;
            }

            $rows[] = self::headRow($head);
        }

        usort($rows, fn (array $a, array $b) => strcmp($a['code'], $b['code']));

        return $rows;
    }

    /**
     * FR-M04.06-04 additions run for one default heading: every business
     * of the heading's template whose books are set up and that has no
     * account with the code gets it. Nothing else changes. Runs in chunks
     * of 100 businesses, each in its own transaction (stand-in for the
     * queued ApplyTemplateAdditions job).
     *
     * @return array{businesses: int, rows: int, skipped: int}
     */
    public static function addHead(DefaultHead $head): array
    {
        $result = ['businesses' => 0, 'rows' => 0, 'skipped' => 0];
        $row = self::headRow($head);

        Business::query()->whereIn('status', ['active', 'suspended'])
            ->chunkById(100, function ($businesses) use ($head, $row, &$result) {
                foreach ($businesses as $business) {
                    if (ChartTemplates::templateFor($business->type) !== $head->template_key) {
                        continue;
                    }

                    $done = DB::transaction(function () use ($business, $head, $row) {
                        $codes = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('code')->all();

                        if ($codes === []) {
                            return null; // books not set up yet: setUp() will add it
                        }

                        if (in_array($head->code, $codes, true)) {
                            return false;
                        }

                        self::make($business, $head->template_key, $row, null);

                        return true;
                    });

                    if ($done === true) {
                        $result['businesses']++;
                        $result['rows']++;
                    } elseif ($done === false) {
                        $result['skipped']++;
                    }
                }
            });

        return $result;
    }

    /** Active default headings of a template, or null when the admin keeps none for it. */
    private static function adminHeads(string $key): ?\Illuminate\Support\Collection
    {
        try {
            $all = DefaultHead::query()->where('template_key', $key)->get();
        } catch (QueryException) {
            return null; // table not migrated yet
        }

        if ($all->isEmpty()) {
            return null;
        }

        return $all->where('status', DefaultHead::ACTIVE)->sortBy('code')->values();
    }

    private static function headRow(DefaultHead $head): array
    {
        return [
            'code' => $head->code,
            'name_bn' => $head->name_bn,
            'name_en' => $head->name_en,
            'type' => $head->account_type,
            'subtype' => $head->account_type,
            'parent_code' => null,
            'is_payment_account' => false,
            'is_category' => true,
            'is_system' => false,
            'requires_party' => false,
            'normal_balance' => Account::normalBalanceFor($head->account_type, $head->account_type),
            'sort' => (int) $head->sort,
        ];
    }

    private static function make(Business $business, string $key, array $row, ?string $parentId): Account
    {
        $account = new Account(['name_bn' => $row['name_bn'], 'name_en' => $row['name_en']]);
        $account->forceFill([
            'business_id' => $business->getKey(),
            'code' => $row['code'],
            'account_type' => $row['type'],
            'subtype' => $row['subtype'],
            'parent_id' => $parentId,
            'normal_balance' => $row['normal_balance'],
            'is_payment_account' => $row['is_payment_account'],
            'is_category' => $row['is_category'],
            'is_system' => $row['is_system'],
            'requires_party' => $row['requires_party'],
            'template_code' => $row['code'],
            'template_key' => $key,
            'sort' => $row['sort'],
        ])->save();

        return $account;
    }
}
