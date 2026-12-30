<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\ServiceBooks\Support\BillWriter;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServicePlans\Models\ContractPayment;
use App\Modules\ServicePlans\Models\ContractVisit;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Support\Types\ContractType;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * M81.16 A yearly contract in the provider's own books. A year that is not
 * worked yet is no income:
 *
 *  begin()    Dr the customer / Cr 2160 with the whole price;
 *  paid()     Dr money / Cr the customer, for each payment;
 *  visit()    Dr 2160 / Cr income of services, the share of a visit that is done;
 *  over()     what is left in 2160: given back, taken off what was not paid, and the rest as income.
 *
 * So 2160 is always the worth of the visits that are not done yet, and what
 * the customer owes is always the price less what was paid. Written only when
 * the business had "write by itself" on as the contract began (in_books).
 * begin, paid and over are written with the step of the provider and refuse
 * it when the books refuse. A visit is written after its booking ended: that
 * must not fail, so the job tries again. Added by hand (batch 48).
 */
final class ContractBooks
{
    /** In the transaction of the yes; the contract is locked. */
    public static function begin(ServiceContract $c, string $userId): void
    {
        $business = Business::query()->findOrFail($c->business_id);

        if (! BooksSettings::auto($business)) {
            return;
        }

        $party = BillWriter::customer($business, (string) $c->user?->mobile, (string) $c->buyer_name);
        $voucher = self::write($business, 'service_plan', $c, (string) $party->getKey(), 'begin.'.$c->getKey(), self::today(), [self::line($business, ContractType::OWED, 'credit', $c->price_paisa)], $userId);
        $c->forceFill(['in_books' => true, 'party_id' => $party->getKey(), 'start_voucher_id' => $voucher->getKey()])->save();
    }

    public static function paid(ServiceContract $c, ContractPayment $p, string $userId): void
    {
        if (! $c->in_books) {
            return;
        }

        $business = Business::query()->findOrFail($c->business_id);
        $account = BooksSettings::accountId($business, $p->method) ?? throw new ContractException('no_account', field: 'method');
        $voucher = self::write($business, 'service_plan_pay', $c, (string) $c->party_id, 'pay.'.$p->getKey(), $p->taken_on->toDateString(),
            [self::line($business, ContractType::DUE, 'credit', $p->amount_paisa), ...SaleBuilder::moneyLines($business, [['account_id' => $account, 'amount' => Money::toTaka($p->amount_paisa)]])], $userId);
        $p->forceFill(['voucher_id' => $voucher->getKey()])->save();
    }

    /**
     * The contract is over: nothing is owed in visits any more. $back is what the customer got back now; what was never paid of the rest is taken
     * off what they owe, and what is left stays with the provider. Nothing left = nothing to write.
     */
    public static function over(ServiceContract $c, int $back, ?string $method, string $userId): void
    {
        $left = $c->price_paisa - $c->worked();

        if (! $c->in_books || $left < 1 || $c->end_voucher_id !== null) {
            return;
        }

        $business = Business::query()->findOrFail($c->business_id);
        self::visits($c, $userId);
        // At the end of the term the whole price is owed; after an early end only what was done.
        $off = $c->state === ServiceContract::ENDED ? 0 : min($left - $back, max(0, $c->price_paisa - $c->paid()));
        $kept = $left - $back - $off;
        $lines = [self::line($business, ContractType::OWED, 'debit', $left)];
        $kept > 0 && $lines[] = self::line($business, ContractType::KEPT, 'credit', $kept);

        if ($back > 0) {
            $account = BooksSettings::accountId($business, (string) $method) ?? throw new ContractException('no_account', field: 'method');
            $lines = [...$lines, ...SaleBuilder::moneyLines($business, [['account_id' => $account, 'amount' => Money::toTaka($back)]], 'back')];
        }

        // Once for each time: an early end that was undone may be written again.
        $again = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'service_plan_end')->where('meta->service_contract->id', (string) $c->getKey())->count();
        $voucher = self::write($business, 'service_plan_end', $c, (string) $c->party_id, 'end.'.$c->getKey().'.'.$again, self::today(), $lines, $userId);
        $c->forceFill(['end_voucher_id' => $voucher->getKey()])->save();
    }

    /** The visits that are done and not in the books yet. The contract is locked. */
    public static function visits(ServiceContract $c, string $userId): void
    {
        if (! $c->in_books) {
            return;
        }

        $business = Business::query()->findOrFail($c->business_id);

        foreach ($c->visits()->where('state', ContractVisit::DONE)->whereNull('voucher_id')->where('worth_paisa', '>', 0)->reorder('done_at')->get() as $visit) {
            $day = self::open($business, $visit->done_at);
            $lines = [self::line($business, ContractType::OWED, 'debit', $visit->worth_paisa), self::line($business, SalesSettings::incomeAccount($business, 'service'), 'credit', $visit->worth_paisa)];
            $voucher = self::write($business, 'service_plan_visit', $c, (string) $c->party_id, 'visit.'.$visit->getKey(), $day, $lines, $userId);
            $visit->forceFill(['voucher_id' => $voucher->getKey()])->save();
        }
    }

    /**
     * Whatever is still to be written of this contract, by itself: never throws. Written at once when one of the provider's people pressed the
     * button, and by the job for everybody else (as JobBooks does).
     */
    public static function follow(string $contractId): bool
    {
        $business = Business::query()->find(ServiceContract::query()->whereKey($contractId)->value('business_id'));
        $userId = $business === null ? null : JobBooks::actor((string) $business->getKey());

        if ($userId === null || $userId === '') {
            return false;
        }

        try {
            JobBooks::within($business, $userId, fn () => DB::transaction(function () use ($contractId, $userId) {
                $c = ServiceContract::query()->lockForUpdate()->findOrFail($contractId);
                self::visits($c, $userId);

                if ($c->state === ServiceContract::ENDED || ($c->state === ServiceContract::CANCELLED && $c->ran() && $c->settled_at !== null)) {
                    self::over($c, $c->state === ServiceContract::ENDED ? 0 : (int) $c->back_paisa, $c->back_method, $userId);
                }
            }));

            return true;
        } catch (Throwable $e) {
            Log::warning('service_contracts.books failed', ['contract' => $contractId, 'error' => $e->getMessage()]);

            return false;
        }
    }

    // -------------------------------------------------------------- inside

    /** @param list<array<string, mixed>> $lines */
    private static function write(Business $business, string $type, ServiceContract $c, string $partyId, string $about, string $day, array $lines, string $userId): Voucher
    {
        return Vouchers::create($business, $type, ['voucher_date' => $day, 'party_id' => $partyId, 'notes' => (string) __('service_contracts.notes.'.$type, ['number' => $c->number], 'bn'),
            'meta' => ['service_contract' => ['id' => (string) $c->getKey(), 'number' => (string) $c->number]],
            'client_uuid' => Uuid::uuid5(Uuid::uuid5(Uuid::NAMESPACE_URL, 'hisabdali.service_contracts'), $about)->toString()], $lines, $userId, 'system', Posting::ONLINE);
    }

    /** @return array<string, mixed> */
    private static function line(Business $business, string $code, string $side, int $paisa): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $code)->getKey(), 'side' => $side, 'amount_paisa' => $paisa];
    }

    /** The day it happened, or today when that day is closed. */
    private static function open(Business $business, ?\DateTimeInterface $at): string
    {
        $day = $at === null ? self::today() : Carbon::instance($at)->setTimezone('Asia/Dhaka')->toDateString();
        $closed = $business->getAttribute('lock_date');

        return $closed !== null && $day <= Carbon::parse($closed)->toDateString() ? self::today() : $day;
    }

    private static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
