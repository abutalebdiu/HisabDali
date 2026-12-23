<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Models\User;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceWarranty\Models\ServiceCompensation as Row;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M81.13 A sum for the buyer, decided by an admin on a complaint about a
 * service, with a reason both sides read. Off at the start; the limit is a
 * percent of the bill of the job and a sum, whichever is less, and the
 * complaint must have come within comp_days of the work.
 *
 * It is never automatic and moves no money by itself. An admin hands the
 * money to the buyer outside of HisabDali and writes down how, with a
 * reference (paid). When it was HisabDali's money, the same moment puts that
 * sum on the provider's account with HisabDali (SellerLedger::adjust, note
 * with the number of the booking), so the provider pays it with the other
 * dues. When the provider gave it to the buyer, nothing is owed. Taken back
 * with a reason, the entry on the account goes back too.
 *
 * One sum for a job. The first booking is locked, then the seller's account.
 * Refusals are BookingException with words of lang service_warranty.errors.
 * Added by hand (batch 24).
 */
final class Compensations
{
    public const METHODS = ['cash', 'bkash', 'nagad', 'bank'];

    /** The most the rules allow for this job now, in paisa. @return array{limit: int, bill: int} */
    public static function limit(ServiceBooking $root): array
    {
        $bill = (int) ServiceBill::query()->where('service_booking_id', $root->getKey())->where('kind', ServiceBill::WORK)->value('total_paisa');
        $bp = (int) round((float) ServiceSettings::get('comp_percent') * 100);

        return ['limit' => min(Num::mulDiv($bill, $bp, 10000), (int) ServiceSettings::get('comp_max_paisa')), 'bill' => $bill];
    }

    /** Why there can be no sum on this complaint, as [word, values]; null when there can. @return array{0: string, 1: array<string, string>}|null */
    public static function whyNot(Complaint $complaint): ?array
    {
        if (! $complaint->isService() || ! $complaint->isBy(Complaint::BUYER)) {
            return ['comp_not_here', []];
        }
        if (! ServiceSettings::get('comp_on')) {
            return ['comp_off', []];
        }

        $root = Warranty::root($complaint->booking);
        $days = (int) ServiceSettings::get('comp_days');

        return match (true) {
            $root->state !== ServiceBooking::DONE || $root->done_at === null => ['comp_not_done', []],
            $complaint->opened_at->gt($root->done_at->copy()->addDays($days)) => ['comp_late', ['days' => Display::number($days)]],
            self::of($root) !== null => ['comp_once', []],
            self::limit($root)['limit'] < 1 => ['comp_nothing', []],
            default => null,
        };
    }

    /** The sum that counts for this job; not one that was taken back. */
    public static function of(ServiceBooking $root): ?Row
    {
        return Row::query()->where('service_booking_id', $root->getKey())->where('state', '!=', Row::CANCELLED)->first();
    }

    /** @throws BookingException */
    public static function decide(Complaint $complaint, int $paisa, string $reason, User $admin): Row
    {
        $root = Warranty::root($complaint->booking()->firstOrFail());

        return DB::transaction(function () use ($complaint, $root, $paisa, $reason, $admin) {
            $root = Bookings::lock((string) $root->getKey());

            if (($why = self::whyNot($complaint)) !== null) {
                throw self::no($why[0], $why[1]);
            }

            ['limit' => $limit, 'bill' => $bill] = self::limit($root);
            $paisa > 0 || throw self::no('comp_amount');
            $paisa <= $limit || throw self::no('comp_more', ['limit' => Money::show($limit)]);
            $row = (new Row)->forceFill([
                'complaint_id' => $complaint->getKey(), 'service_booking_id' => $root->getKey(), 'business_id' => $complaint->business_id, 'user_id' => $root->user_id, 'amount_paisa' => $paisa, 'limit_paisa' => $limit, 'bill_paisa' => $bill,
                'reason' => $reason, 'state' => Row::DECIDED, 'decided_by' => $admin->getKey(), 'decided_at' => now(),
            ]);
            $row->save();
            self::audit($row, $root, 'decided', ['limit_paisa' => $limit, 'reason' => $reason]);
            self::tell($row, $root, 'decided', ['reason' => $reason]);

            return $row;
        });
    }

    /** The buyer has the money. @param string $from Row::FROM_US or Row::FROM_PROVIDER @throws BookingException */
    public static function paid(string $id, string $from, string $method, string $reference, User $admin): Row
    {
        in_array($from, [Row::FROM_US, Row::FROM_PROVIDER], true) && in_array($method, self::METHODS, true) || throw self::no('again');

        return self::under($id, function (Row $row, ServiceBooking $root) use ($from, $method, $reference, $admin) {
            if ($row->state === Row::PAID) {
                // The button was pressed twice.
                return;
            }

            $row->state === Row::DECIDED || throw self::no('comp_state');
            $row->forceFill(['state' => Row::PAID, 'paid_from' => $from, 'method' => $method, 'reference' => mb_substr($reference, 0, 60), 'paid_by' => $admin->getKey(), 'paid_at' => now()])->save();
            $from === Row::FROM_US && SellerLedger::adjust($row->business()->firstOrFail(), $row->amount_paisa, (string) __('service_warranty.comp.ledger', ['number' => $root->number], 'bn'), (string) $admin->getKey());
            self::audit($row, $root, 'paid', ['from' => $from, 'method' => $method, 'reference' => $row->reference]);
            self::tell($row, $root, 'paid', provider: $from === Row::FROM_US ? 'charged' : 'paid');
        });
    }

    /** Not after all, or written wrong; also one that was paid. @throws BookingException */
    public static function takeBack(string $id, string $why, User $admin): Row
    {
        return self::under($id, function (Row $row, ServiceBooking $root) use ($why, $admin) {
            if ($row->state === Row::CANCELLED) {
                return;
            }

            $charged = $row->state === Row::PAID && $row->paid_from === Row::FROM_US;
            $row->forceFill(['state' => Row::CANCELLED, 'cancelled_by' => $admin->getKey(), 'cancelled_at' => now(), 'cancel_why' => mb_substr($why, 0, 300)])->save();
            $charged && SellerLedger::adjust($row->business()->firstOrFail(), -$row->amount_paisa, (string) __('service_warranty.comp.ledger_back', ['number' => $root->number], 'bn'), (string) $admin->getKey());
            self::audit($row, $root, 'taken_back', ['reason' => $why]);
            self::tell($row, $root, 'taken_back', ['reason' => $why]);
        });
    }

    /** M01.05 The row stays for the provider's account and the law, without the person. */
    public static function forget(string $userId): void
    {
        Row::query()->where('user_id', $userId)->update(['user_id' => null]);
    }

    /** @param callable(Row, ServiceBooking): void $do */
    private static function under(string $id, callable $do): Row
    {
        $booking = (string) Row::query()->whereKey($id)->valueOrFail('service_booking_id');

        return DB::transaction(function () use ($id, $booking, $do) {
            $root = Bookings::lock($booking);
            $row = Row::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $do($row, $root);

            return $row;
        });
    }

    /** @param array<string, string> $values */
    private static function no(string $word, array $values = []): BookingException
    {
        return new BookingException('service_warranty.errors.'.$word, $values, 'comp');
    }

    /** @param array<string, string> $fill @param string|null $provider other words for the provider */
    private static function tell(Row $row, ServiceBooking $root, string $key, array $fill = [], ?string $provider = null): void
    {
        // A notice is short; the whole reason stands on the page of the complaint.
        $fill = array_map(fn (string $v) => Str::limit($v, 120), $fill) + ['amount' => fn () => Money::show($row->amount_paisa)];
        $once = $row->getKey().$key;
        DB::afterCommit(function () use ($row, $root, $key, $fill, $provider, $once) {
            BookingNotices::buyer($root, 'service_warranty.notice.buyer.comp_'.$key, $once, $fill);
            BookingNotices::provider($root, 'service_warranty.notice.provider.comp_'.($provider ?? $key), (string) $row->business_id, $once, $fill);
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(Row $row, ServiceBooking $root, string $what, array $meta): void
    {
        Audit::record('platform.service_compensation.'.$what, $row, summary: __('service_warranty.audit.comp_'.$what, ['number' => $root->number, 'amount' => Money::toTaka($row->amount_paisa)], 'bn'), meta: ['amount_paisa' => $row->amount_paisa] + $meta, business: (string) $row->business_id);
    }
}
