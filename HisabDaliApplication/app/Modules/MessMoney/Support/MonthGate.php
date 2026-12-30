<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Mess\Support\Mess;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * M54.05 The books of a mess ask here before a cost is written or taken back,
 * from whatever page (the common expense page, a regular bill, a charge of a
 * transfer): a closed month keeps its costs until it is opened again. What a
 * phone wrote without internet is never refused; like an entry of a locked
 * year (BR-M13.11-04) it goes to the first open day and is marked as late.
 *
 * Asked by Ledger\Support\Posting, which holds the lock of the business; the
 * parts of a month (2230, 4991) are no costs and pass. Added by hand (batch 51).
 */
final class MonthGate
{
    /**
     * @param  list<string>  $accountIds  accounts of the entry
     * @return string the day the entry goes to
     *
     * @throws PostingException month_closed
     */
    public static function day(Business $business, array $accountIds, string $day, string $channel): string
    {
        if ((string) $business->type !== Mess::TYPE || ! Months::isClosed($business, substr($day, 0, 7))
            || ! Account::query()->withoutGlobalScope('business')->whereIn('id', $accountIds)->where('account_type', 'expense')->exists()) {
            return $day;
        }

        if ($channel === Posting::ONLINE) {
            throw new PostingException(PostingException::MONTH_CLOSED, ['month' => substr($day, 0, 7), 'name' => Months::label(substr($day, 0, 7))]);
        }

        return CarbonImmutable::parse(Mess::days(trim((string) Months::last($business)->month))[1])->addDay()->toDateString();
    }

    /** Where the month is opened again, for a page that shows this refusal; null for others and for who may not. @return array{url: string, text: string}|null */
    public static function link(Throwable $e): ?array
    {
        if (! $e instanceof PostingException || $e->reason !== PostingException::MONTH_CLOSED || ! Access::allows('home.mess.account.manage')) {
            return null;
        }

        return ['url' => route('panel.mess_months.show', $e->context['month']), 'text' => (string) __('mess_money.months.go_open', ['month' => $e->context['name']])];
    }
}
