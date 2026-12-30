<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\ServiceBooks\Models\JobBook;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.11 From the booking by itself into the provider's own books. The only
 * place that writes service_job_books and service_book_entries.
 *
 * ServiceJobs and ServiceBills call the eight steps through DB::afterCommit;
 * each only says "look at this booking again" (sync), so a step that was
 * missed or comes twice does no harm. Nothing here throws, and nothing here
 * undoes the step in the booking. Each voucher is written in a transaction of
 * its own under the lock of the book's row; what the books refuse stays as a
 * problem with its reason on the page of the booking, and is tried again by
 * the job (run) and by the button.
 *
 * - Written at once when one of the provider's people pressed the button. What
 *   a buyer, an admin or a payment company did is written by the job, a minute
 *   later at most: the books and the log of a business are no place for the
 *   name and the address of whoever sits at the other end.
 * - The job card is always kept; vouchers only while the business has
 *   "write by itself" on. What happened while it was off stays "off" until
 *   somebody presses the button.
 * - Money waits for its sale: a collection is never written before it.
 * - A sale taken out by hand is never written again, nor anything after it.
 *
 * Lock order: the book's row, then what the engines lock. Added by hand
 * (batch 23).
 */
final class JobBooks
{
    public static function confirmed(ServiceBooking $booking): void
    {
        self::quietly((string) $booking->getKey());
    }

    public static function started(ServiceBooking $booking): void
    {
        self::quietly((string) $booking->getKey());
    }

    public static function done(ServiceBooking $booking): void
    {
        self::quietly((string) $booking->getKey());
    }

    /** Cancelled, or gone from this provider (called off, nobody came): its card is cancelled. */
    public static function cancelled(ServiceBooking $booking): void
    {
        self::quietly((string) $booking->getKey());
    }

    public static function billed(ServiceBill $bill): void
    {
        self::quietly((string) $bill->service_booking_id);
    }

    public static function paid(ServiceBillPayment $payment): void
    {
        self::quietly(fn () => (string) $payment->bill?->service_booking_id);
    }

    public static function undone(ServiceBillPayment $payment): void
    {
        self::quietly(fn () => (string) $payment->bill?->service_booking_id);
    }

    public static function letOff(ServiceBill $bill): void
    {
        self::quietly((string) $bill->service_booking_id);
    }

    /**
     * The button on the page: everything of this booking that is not in the
     * books yet, also what happened while the switch was off.
     *
     * @param  array{without_stock?: bool, today?: bool}  $choice  parts not out of the stock; written with today's day
     * @return bool nothing is left to write
     */
    public static function again(Business $business, ServiceBooking $booking, array $choice = []): bool
    {
        $book = JobBook::query()->where('service_booking_id', $booking->getKey())->where('business_id', $business->getKey())->first();
        $choice = array_filter(array_intersect_key($choice, ['without_stock' => true, 'today' => true]));

        if ($book !== null && $choice !== []) {
            $book->forceFill($choice)->save();
        }

        self::sync((string) $booking->getKey(), push: true);

        return ! BookEntry::query()->where('business_id', $business->getKey())->whereHas('book', fn (Builder $q) => $q->where('service_booking_id', $booking->getKey()))->open()->exists();
    }

    /** The job, every minute: what somebody else than the provider did, what is due to be tried again, and what was missed because a request broke off. @return array{tried: int} */
    public static function run(): array
    {
        $limit = (int) BooksSettings::get('job_batch');
        $since = now()->subDays((int) BooksSettings::get('look_back_days'));
        $due = BookEntry::query()->join('service_job_books as b', 'b.id', '=', 'service_book_entries.service_job_book_id')->open()->where('next_try_at', '<=', now())->orderBy('next_try_at')->limit($limit)->pluck('b.service_booking_id');
        // Bills and payments of the last days without an entry, or whose payment was undone meanwhile; and cards that stand where the booking is not any more.
        $bills = ServiceBill::query()->where('issued_at', '>=', $since)->whereNotNull('business_id')->whereNotExists(fn ($q) => $q->from('service_book_entries as e')->whereColumn('e.service_bill_id', 'service_bills.id')->where('e.kind', BookEntry::SALE))
            ->orderBy('issued_at')->limit($limit)->pluck('service_booking_id');
        $payments = ServiceBillPayment::query()->join('service_bills as s', 's.id', '=', 'service_bill_payments.service_bill_id')->leftJoin('service_book_entries as e', 'e.service_bill_payment_id', '=', 'service_bill_payments.id')
            ->where(fn ($q) => $q->where('service_bill_payments.taken_at', '>=', $since)->orWhere('service_bill_payments.undone_at', '>=', $since))
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('e.id')->whereNull('service_bill_payments.undone_at'))->orWhere(fn ($w) => $w->whereNotNull('service_bill_payments.undone_at')->where('e.state', BookEntry::WRITTEN)))
            ->whereNotNull('s.business_id')->limit($limit)->pluck('s.service_booking_id');
        $jobs = ServiceBooking::query()->whereNotNull('business_id')->where(fn ($q) => $q->whereIn('state', ServiceBooking::GOING_ON)->orWhere('done_at', '>=', $since))
            ->whereNotExists(fn ($q) => $q->from('service_job_books as b')->whereColumn('b.service_booking_id', 'service_bookings.id')->whereColumn('b.business_id', 'service_bookings.business_id')
                ->whereRaw("(b.state = 'completed' OR b.state = CASE service_bookings.state WHEN 'started' THEN 'active' WHEN 'done' THEN 'completed' ELSE 'planned' END)"))
            ->orderBy('id')->limit($limit)->pluck('id');
        // Cards still open of a booking that is not going on, or that somebody else has now.
        $gone = JobBook::query()->join('service_bookings as s', 's.id', '=', 'service_job_books.service_booking_id')->whereIn('service_job_books.state', [JobBook::PLANNED, JobBook::ACTIVE])
            ->where(fn ($q) => $q->whereNotIn('s.state', [...ServiceBooking::GOING_ON, ServiceBooking::DONE])->orWhereRaw('service_job_books.business_id IS DISTINCT FROM s.business_id'))->limit($limit)->pluck('service_job_books.service_booking_id');
        $ids = $due->concat($bills)->concat($payments)->concat($jobs)->concat($gone)->map(fn ($id) => (string) $id)->unique();
        $ids->each(self::quietly(...));

        return ['tried' => $ids->count()];
    }

    // -------------------------------------------------------------- the work

    /** @param string|Closure(): string $bookingId */
    private static function quietly(string|Closure $bookingId): void
    {
        try {
            $bookingId = is_string($bookingId) ? $bookingId : $bookingId();
            $bookingId === '' || self::sync($bookingId);
        } catch (Throwable $e) {
            Log::warning('service_books.sync failed', ['booking' => is_string($bookingId) ? $bookingId : null, 'error' => $e->getMessage()]);
        }
    }

    /** Brings the books of every provider of this booking to where the booking, its bills and its money are. */
    private static function sync(string $bookingId, bool $push = false): void
    {
        $booking = ServiceBooking::query()->find($bookingId);

        if ($booking === null) {
            return;
        }

        $bills = $booking->bills()->whereNotNull('business_id')->get()->groupBy(fn (ServiceBill $b) => (string) $b->business_id);
        $ids = JobBook::query()->where('service_booking_id', $bookingId)->pluck('business_id')->push($booking->business_id)->concat($bills->keys())->filter()->map(fn ($id) => (string) $id)->unique();

        foreach (Business::query()->whereKey($ids->all())->get() as $business) {
            $userId = self::actor((string) $business->getKey());

            if ($userId === null) {
                continue;
            }

            self::within($business, $userId, function () use ($booking, $business, $userId, $bills, $push) {
                $mine = $bills->get((string) $business->getKey(), collect());
                $book = JobCards::follow($booking, $business, $userId, $mine->isNotEmpty());

                if ($book === null) {
                    return;
                }

                $writer = new BillWriter($business, $booking, $book, $userId);

                foreach ($mine as $bill) {
                    self::bill($writer, $book, $bill, $push || BooksSettings::auto($business), $push);
                }
            });
        }
    }

    private static function bill(BillWriter $writer, JobBook $book, ServiceBill $bill, bool $on, bool $push): void
    {
        $write = fn (BookEntry $e, Closure $do) => self::write($e, $do, $on, $push);
        $sale = $write(self::entry($book, BookEntry::SALE, $bill, $bill->total_paisa - $bill->service_fee_paisa), fn (BookEntry $e) => BillWriter::sellable($bill) ? $writer->sale($bill, $e) : null);
        $fee = $bill->service_fee_paisa > 0 ? self::entry($book, BookEntry::FEE, $bill, $bill->service_fee_paisa) : null;
        $payments = $bill->payments()->get();
        $entries = BookEntry::query()->where('service_bill_id', $bill->getKey())->where('kind', BookEntry::PAYMENT)->get()->keyBy('service_bill_payment_id');

        foreach ($payments->whereNotNull('undone_at') as $payment) {
            self::takeBack($entries->get($payment->getKey()), $payment);
        }

        // The money follows the sale: it waits while the sale cannot be written, and stays out when that is out.
        $follow = in_array($sale->state, [BookEntry::WRITTEN, BookEntry::NOTHING], true);
        $rest = collect([$fee])->filter()->concat($payments->whereNull('undone_at')->map(fn (ServiceBillPayment $p) => self::entry($book, BookEntry::PAYMENT, $bill, $p->amount_paisa, $p)))->concat(self::letOffs($book, $bill));

        if (! $follow) {
            if (in_array($sale->state, [BookEntry::OFF, BookEntry::TAKEN_OUT], true)) {
                $rest->filter(fn (BookEntry $e) => $e->isOpen())->each(fn (BookEntry $e) => $e->forceFill(['state' => BookEntry::OFF, 'problem' => null, 'note' => null, 'next_try_at' => null])->save());
            } else {
                // Tried again together with the sale, not every time the job looks.
                $rest->where('state', BookEntry::WAITING)->each(fn (BookEntry $e) => $e->forceFill(['next_try_at' => $sale->next_try_at])->save());
            }

            return;
        }

        $voucher = $sale->voucher_id === null ? null : $sale->voucher()->first();

        foreach ($rest as $entry) {
            $write($entry, fn (BookEntry $e) => match ($e->kind) {
                BookEntry::FEE => $writer->fee($bill, $e),
                BookEntry::PAYMENT => $writer->payment($bill, $e, $voucher),
                default => $writer->letOff($bill, $e, $voucher),
            });
        }
    }

    /** The entry of one thing, made when it is not there. */
    private static function entry(JobBook $book, string $kind, ServiceBill $bill, int $paisa, ?ServiceBillPayment $payment = null): BookEntry
    {
        $find = fn () => $payment !== null ? BookEntry::query()->where('service_bill_payment_id', $payment->getKey())->first() : BookEntry::query()->where('service_bill_id', $bill->getKey())->where('kind', $kind)->first();

        return $find() ?? DB::transaction(function () use ($book, $kind, $bill, $paisa, $payment, $find) {
            JobBook::query()->whereKey($book->getKey())->lockForUpdate()->first();

            return $find() ?? tap(new BookEntry, fn (BookEntry $e) => $e->forceFill([
                'service_job_book_id' => $book->getKey(), 'business_id' => $book->business_id, 'kind' => $kind, 'service_bill_id' => $bill->getKey(), 'service_bill_payment_id' => $payment?->getKey(), 'amount_paisa' => $paisa,
                'state' => BookEntry::WAITING, 'tries' => 0, 'next_try_at' => now(),
            ])->save());
        });
    }

    /** What is let off comes as one sum in the bill: each more of it is an entry. @return \Illuminate\Support\Collection<int, BookEntry> */
    private static function letOffs(JobBook $book, ServiceBill $bill): Collection
    {
        return DB::transaction(function () use ($book, $bill) {
            JobBook::query()->whereKey($book->getKey())->lockForUpdate()->first();
            $have = BookEntry::query()->where('service_bill_id', $bill->getKey())->where('kind', BookEntry::LET_OFF)->orderBy('created_at')->orderBy('id')->get();
            $more = (int) ServiceBill::query()->whereKey($bill->getKey())->value('let_off_paisa') - (int) $have->sum('amount_paisa');

            return $more < 1 ? $have : $have->push(tap(new BookEntry, fn (BookEntry $e) => $e->forceFill([
                'service_job_book_id' => $book->getKey(), 'business_id' => $book->business_id, 'kind' => BookEntry::LET_OFF, 'service_bill_id' => $bill->getKey(), 'amount_paisa' => $more, 'state' => BookEntry::WAITING, 'tries' => 0, 'next_try_at' => now(),
            ])->save()));
        });
    }

    /** Writes one entry when its time is there; the entry as it stands afterwards. @param Closure(BookEntry): ?Voucher $do null = there is nothing to write */
    private static function write(BookEntry $entry, Closure $do, bool $on, bool $push): BookEntry
    {
        if ($entry->state === BookEntry::OFF && $push) {
            $entry->forceFill(['state' => BookEntry::WAITING, 'tries' => 0])->save();
        }
        if (! $entry->isOpen() || (! $push && $entry->state === BookEntry::PROBLEM && ($entry->next_try_at === null || $entry->next_try_at->isFuture()))) {
            return $entry;
        }
        if (! $on) {
            $entry->forceFill(['state' => BookEntry::OFF, 'problem' => null, 'note' => null, 'next_try_at' => null])->save();

            return $entry;
        }

        try {
            return DB::transaction(function () use ($entry, $do) {
                JobBook::query()->whereKey($entry->service_job_book_id)->lockForUpdate()->first();
                $row = BookEntry::query()->findOrFail($entry->getKey());

                if (! $row->isOpen() || $row->payment()->whereNotNull('undone_at')->exists()) {
                    return $row;
                }

                $voucher = $do($row);
                $row->forceFill(['voucher_id' => $voucher?->getKey(), 'problem' => null, 'note' => null, 'next_try_at' => null, 'state' => match (true) {
                    $voucher === null => BookEntry::NOTHING,
                    // It was written once before and somebody took it out.
                    $voucher->isReversed() => BookEntry::TAKEN_OUT,
                    default => BookEntry::WRITTEN,
                }])->save();

                return $row;
            });
        } catch (Throwable $e) {
            return self::failed($entry, $e);
        }
    }

    private static function failed(BookEntry $entry, Throwable $e): BookEntry
    {
        [$problem, $note] = self::why($e);
        $problem === 'error' && Log::error('service_books.entry not written', ['entry' => (string) $entry->getKey(), 'kind' => $entry->kind, 'exception' => $e]);
        $minutes = ((array) BooksSettings::get('again'))[$entry->tries] ?? null;
        BookEntry::query()->whereKey($entry->getKey())->open()->update(['state' => BookEntry::PROBLEM, 'problem' => $problem, 'note' => $note === null ? null : mb_substr($note, 0, 250), 'tries' => $entry->tries + 1,
            'next_try_at' => $minutes === null ? null : now()->addMinutes($minutes), 'updated_at' => now()]);

        return $entry->refresh();
    }

    /** @return array{0: string, 1: ?string} the problem and, where our words do not say all, the words of the refusal */
    private static function why(Throwable $e): array
    {
        return match (true) {
            $e instanceof BooksException => [$e->problem, $e->note],
            $e instanceof StockException && $e->reason === StockException::INSUFFICIENT_STOCK => ['stock', (string) ($e->values['item'] ?? '')],
            $e instanceof PostingException && $e->reason === PostingException::PERIOD_LOCKED => ['period', null],
            $e instanceof PostingException && $e->reason === PostingException::BUSINESS_SUSPENDED => ['closed', null],
            $e instanceof SalesException => ['refused', $e->userMessage()],
            default => ($words = Vouchers::message($e)) === null ? ['error', null] : ['refused', $words],
        };
    }

    /** The payment was undone: its voucher goes back, unless it is out already. */
    private static function takeBack(?BookEntry $entry, ServiceBillPayment $payment): void
    {
        if ($entry === null || in_array($entry->state, [BookEntry::UNDONE, BookEntry::TAKEN_OUT], true)) {
            return;
        }

        try {
            DB::transaction(function () use ($entry, $payment) {
                JobBook::query()->whereKey($entry->service_job_book_id)->lockForUpdate()->first();
                $row = BookEntry::query()->findOrFail($entry->getKey());
                $voucher = $row->voucher()->first();
                // Marked first, so that the keeper does not take it for a reversal by hand.
                $row->forceFill(['state' => BookEntry::UNDONE, 'problem' => null, 'note' => null, 'next_try_at' => null])->save();

                if ($voucher !== null && ! $voucher->isReversed()) {
                    SalesService::reverseCollection($voucher, (string) __('service_books.notes.undone', ['why' => mb_substr((string) $payment->undone_why, 0, 180)], 'bn'), self::actor((string) $voucher->business_id));
                }
            });
        } catch (Throwable $e) {
            Log::error('service_books.payment not taken back', ['entry' => (string) $entry->getKey(), 'exception' => $e]);
        }
    }

    // -------------------------------------------------------------- for whom

    /** Runs with the books of this provider open, whatever is open now. Open since batch 48 for yearly contracts (ServicePlans\Support\ContractBooks). @param Closure(): void $do */
    public static function within(Business $business, string $userId, Closure $do): void
    {
        if (CurrentBusiness::id() === (string) $business->getKey()) {
            $do();

            return;
        }

        [$before, $member] = [CurrentBusiness::get(), CurrentBusiness::membership()];
        $own = Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $userId)->first();

        try {
            CurrentBusiness::clear();
            $own === null ? app()->instance('hisab.business', $business) : CurrentBusiness::set($business, $own);
            $do();
        } finally {
            CurrentBusiness::clear();
            $before === null || ($member === null ? app()->instance('hisab.business', $before) : CurrentBusiness::set($before, $member));
        }
    }

    /** Whose name the vouchers carry: the member who pressed the button, or in the job the owner. Null for anybody else: the job does it. Open since batch 48, as within(). */
    public static function actor(string $businessId): ?string
    {
        $id = Auth::guard('web')->id();

        if ($id === null) {
            return app()->runningInConsole() ? (string) Business::query()->whereKey($businessId)->value('owner_id') : null;
        }

        return Membership::withoutGlobalScope('business')->where('business_id', $businessId)->where('user_id', $id)->where('status', Membership::ACTIVE)->exists() ? (string) $id : null;
    }
}
