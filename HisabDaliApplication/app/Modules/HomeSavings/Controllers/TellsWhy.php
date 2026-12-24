<?php

namespace App\Modules\HomeSavings\Controllers;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\HomeSavings\Support\HomeException;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Loans\Support\LoanException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M52.03, M52.04 What the pages of savings and of lending share: a refusal goes back to its box in plain words, the places of money, and the reason of an undo that is only tapped. Added by hand (batch 32). */
trait TellsWhy
{
    private static function home(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, array $boxes = [], string $else = 'form'): RedirectResponse
    {
        try {
            return $do();
        } catch (HomeException|LoanException|VoucherException|PostingException $e) {
            [$at, $words] = match (true) {
                $e instanceof HomeException => [$e->field, $e->userMessage()],
                $e instanceof LoanException => [$e->field(), $e->userMessage()],
                $e instanceof VoucherException => [$e->field() ?? $else, (string) Vouchers::message($e)],
                default => [$else, (string) Vouchers::message($e)],
            };

            return back()->withInput()->withErrors([$boxes[$at] ?? $at => $words])->with('error', $words);
        }
    }

    /**
     * The places money can be, and the one used last with this saving or loan.
     *
     * @param  iterable<Voucher>  $entries  the newest first
     * @return array{accounts: array<string, string>, account: ?string}
     */
    private static function places(iterable $entries = []): array
    {
        $accounts = MoneyAccounts::options();

        foreach ($entries as $voucher) {
            $last = (string) $voucher->lines->firstWhere('line_kind', 'payment')?->account_id;

            if ($last !== '' && isset($accounts[$last])) {
                return ['accounts' => $accounts, 'account' => $last];
            }
        }

        return ['accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts)];
    }

    /** Somebody at home need not think up a reason: one is tapped, in words that say enough for the books. */
    private static function reason(Request $request): string
    {
        $key = $request->validate(['reason' => ['required', ...FieldRules::oneOf(array_keys((array) __('home_savings.undo_reasons')))]], attributes: (array) __('home_savings.fields'))['reason'];

        return (string) __('home_savings.undo_reasons.'.$key);
    }
}
