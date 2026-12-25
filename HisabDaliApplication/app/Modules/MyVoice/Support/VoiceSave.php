<?php

namespace App\Modules\MyVoice\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\Tiles;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\MyTasks\Support\TaskInput;
use App\Modules\MyTasks\Support\Tasks;
use App\Support\Access\Access;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M56.05 Saves what a person checked: a task through Tasks::add, a cost or an
 * income through CategoryVouchers::record. All or nothing, and a page sent
 * twice counts once, since each line has a key of its own made from the key
 * of the page. Added by hand (batch 34).
 */
final class VoiceSave
{
    /** @param list<array<string, mixed>> $items checked fields (ConfirmRequest) @return list<MyTask|Voucher> */
    public static function all(Business $business, array $items, string $formKey, string $userId): array
    {
        return DB::transaction(function () use ($business, $items, $formKey, $userId) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['my_voice.'.$formKey]);
            $out = [];

            foreach ($items as $n => $item) {
                $key = Uuid::uuid5($formKey, 'item.'.$n)->toString();

                if ($item['kind'] === 'skip') {
                    continue;
                }

                $out[] = $item['kind'] === Reader::TASK
                    ? Tasks::add($business, TaskInput::data($item) + ['form_key' => $key], $userId)
                    : self::money($business, $item, $key, $userId);
            }

            return $out;
        });
    }

    /** What this person may write here: task, expense, income. @return list<string> */
    public static function kinds(): array
    {
        return array_values(array_filter(Reader::KINDS, fn (string $k) => Access::allows(self::key($k))));
    }

    public static function key(string $kind): string
    {
        return [Reader::TASK => 'home.assistant.task.manage', Reader::EXPENSE => 'core.ledger.expense.create', Reader::INCOME => 'core.ledger.income.create'][$kind];
    }

    /** Headings to choose from. @return array<string, string> id => name */
    public static function headings(Business $business, string $kind): array
    {
        return Tiles::headings($business, $kind)->map(fn (Account $a) => $a->label())->all();
    }

    /** Where money is: the first is cash. @return array<string, string> id => name */
    public static function places(Business $business): array
    {
        return array_column(array_map(fn (array $a) => ['id' => (string) $a['account']->getKey(), 'name' => $a['account']->label()], HomeBook::accounts($business)), 'name', 'id');
    }

    /** @param array<string, mixed> $item */
    private static function money(Business $business, array $item, string $key, string $userId): Voucher
    {
        $paisa = Money::toPaisa(number_format((float) $item['amount'], 2, '.', ''));

        return CategoryVouchers::record($business, $item['kind'], [
            'voucher_date' => $item['on'], 'notes' => $item['note'] ?? null, 'client_uuid' => $key,
            'lines' => [['account_id' => $item['heading'], 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $item['account_id'], 'amount_paisa' => $paisa]],
        ], $userId);
    }
}
