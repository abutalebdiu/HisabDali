<?php

namespace App\Modules\Disputes\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Models\DisputeMessage;
use App\Modules\Disputes\Models\DisputePhoto;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\PlatformRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.02 When buyer and seller do not agree HisabDali decides: the only
 * place that writes disputes and its messages. The steps are drawn at
 * App\Modules\Disputes\Models\Dispute.
 *
 *  - It starts from a return the seller refused, did not answer or did not
 *    finish in time, or from a complaint about an order; each of these can
 *    become a dispute once, and an order has one open dispute at a time.
 *  - A decision is carried out when it is final: both sides agree with it,
 *    nobody appeals in appeal_days, or the appeal is decided (by another
 *    admin when there is one). Money given back cannot be fetched again, so
 *    nothing moves while somebody may still appeal; until then holds() of
 *    Complaints is true and the money at the provider waits.
 *  - Goods go back: OrderReturns has the return, agreed, and the seller
 *    cannot refuse it while the buyer has days to send it.
 *  - Money back: out of what the provider still holds (Holds::dispute), at
 *    once; else the seller gives it from their own account in pay_days,
 *    writes how, and the buyer confirms. Not paid in time: marked, admins
 *    told, and the seller's products are not shown (stops(), asked by
 *    Sellers::whyNotPublish) until it is.
 *  - Never more than the buyer paid and did not get back yet: most(),
 *    which returns ask as well.
 *
 * Every step locks the order's row first, then the return or complaint,
 * then the dispute, the seller's account last. Added by hand (batch 16).
 */
final class Disputes
{
    // -------------------------------------------------- asked by the others

    /** Is something about this order still undecided? The money held for it waits (Complaints::holds). */
    public static function waits(SellerOrder $order): bool
    {
        return Dispute::query()->where('seller_order_id', $order->getKey())->whereIn('state', Dispute::UNDECIDED)->exists();
    }

    /** Does this seller owe a buyer money past its day? Then their products are not shown. */
    public static function stops(Business $business): bool
    {
        return Dispute::query()->where('business_id', $business->getKey())->where('state', Dispute::PAYING)->whereNotNull('late_at')->exists();
    }

    /** Every dispute about an order, the newest first. @return Collection<int, Dispute> */
    public static function of(SellerOrder $order): Collection
    {
        return Dispute::query()->where('seller_order_id', $order->getKey())->orderByDesc('opened_at')->orderByDesc('number')->get();
    }

    /**
     * The most that can still go back to the buyer: what they paid, less what returns and disputes gave back or promised.
     * An order paid at the door counts as paid once the money is with the seller or with the one who carried the goods.
     */
    public static function most(SellerOrder $order): int
    {
        $given = (int) Dispute::query()->where('seller_order_id', $order->getKey())->whereNotNull('money_by')->sum('given_paisa');

        if ($order->isOnline()) {
            $hold = Holds::of($order);

            if ($hold === null || $order->isLost()) {
                return 0;
            }

            if (! $order->isSold()) {
                return $hold->left();
            }

            $left = (int) $order->total_paisa - self::returned($order) - $given;

            return max(0, $hold->state === PaymentHold::RELEASED ? $left : min($left, $hold->left()));
        }

        return self::isPaidAtDoor($order) ? max(0, (int) $order->total_paisa - self::returned($order) - $given) : 0;
    }

    /** The buyer gave the money: it is with the seller, or with the one who brought the goods. */
    public static function isPaidAtDoor(SellerOrder $order): bool
    {
        return $order->isSold() && ($order->isPaid() || CodRecords::of($order)?->state === CodRecord::CARRIED);
    }

    /** Inside OrderReturns' own step: the return a dispute is about came to an end by itself, so there is nothing to decide any more. */
    public static function followReturn(SellerOrder $order, OrderReturn $return): void
    {
        $row = Dispute::query()->where('seller_order_id', $order->getKey())->where('order_return_id', $return->getKey())->whereIn('state', Dispute::UNDECIDED)->lockForUpdate()->first();

        if ($row !== null) {
            self::close($row, Dispute::DONE, 'settled', 'system', null);
        }
    }

    // ------------------------------------------------------------ to start

    /** Why no dispute can start about this order now (lang dispute.errors.*), or null when one can. */
    public static function whyNot(SellerOrder $order, ?Complaint $complaint = null): ?string
    {
        $basis = self::basis($order, $complaint);

        return is_string($basis) ? $basis : null;
    }

    /**
     * What a dispute about this order would start from, or why there is nothing (a string).
     *
     * @param  Complaint|null  $complaint  HisabDali starts it from this one
     * @return array{source: string, return: ?OrderReturn, complaint: ?Complaint}|string
     */
    public static function basis(SellerOrder $order, ?Complaint $complaint = null): array|string
    {
        if (Dispute::query()->where('seller_order_id', $order->getKey())->whereNotIn('state', Dispute::OVER)->exists()) {
            return 'one_at_a_time';
        }

        // Paid online and still on the way counts: "it never came" is about money.
        if (! $order->isSold() && ! ($order->isOnline() && $order->state === SellerOrder::HANDED_OVER)) {
            return 'not_delivered';
        }

        $since = now()->subDays((int) DisputeSettings::get('ask_days'));
        $used = fn (OrderReturn $r, string $source) => Dispute::query()->where('order_return_id', $r->getKey())->where('source', $source)->exists();
        $open = OrderReturns::current($order);
        $complaint ??= Complaints::of($order)->first(fn (Complaint $c) => ($c->isOpen() || ($c->closed_at->gte($since) && $c->closed_by !== Complaint::BUYER))
            && ! Dispute::query()->where('complaint_id', $c->getKey())->exists());

        if ($open !== null) {
            return OrderReturns::isLate($open) && ! $used($open, Dispute::FROM_LATE) ? ['source' => Dispute::FROM_LATE, 'return' => $open, 'complaint' => $complaint] : 'return_open';
        }

        $refused = OrderReturns::of($order)->first(fn (OrderReturn $r) => $r->state === OrderReturn::REFUSED && $r->closed_at?->gte($since) && ! $used($r, Dispute::FROM_REFUSED));

        if ($refused !== null) {
            return ['source' => Dispute::FROM_REFUSED, 'return' => $refused, 'complaint' => $complaint];
        }

        return match (true) {
            $complaint === null => 'nothing_first',
            Dispute::query()->where('complaint_id', $complaint->getKey())->exists() => 'nothing_first',
            // The seller answers first; the buyer can ask HisabDali to look at the complaint.
            $complaint->isOpen() && $complaint->support_since === null && $complaint->waits_on === Complaint::SELLER => 'seller_first',
            default => ['source' => Dispute::FROM_COMPLAINT, 'return' => null, 'complaint' => $complaint],
        };
    }

    /** What one can ask for about this order now. @return list<string> */
    public static function choices(SellerOrder $order, ?OrderReturn $return = null): array
    {
        if (! $order->isSold()) {
            return [Dispute::ALL];
        }

        return [...($return !== null || OrderReturns::left($order) !== [] ? [Dispute::RETURN] : []), ...(self::most($order) > 0 ? [Dispute::PART, Dispute::ALL] : [])];
    }

    /**
     * @param  string  $side  buyer, or support from a complaint
     * @param  int|null  $paisa  for a part of the price
     * @param  array<string, int>  $lines  goods to send back when there is no return yet; empty = all of them
     * @param  list<UploadedFile>  $photos
     *
     * @throws DisputeException
     */
    public static function open(SellerOrder $order, string $side, string $wants, ?int $paisa, array $lines, string $body, array $photos, ?string $userId, ?Complaint $complaint = null): Dispute
    {
        try {
            return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($order, $side, $wants, $paisa, $lines, $body, $paths, $userId, $complaint) {
                $row = self::lockOrder($order->getKey());
                $basis = self::basis($row, $complaint);

                if (is_string($basis)) {
                    throw new DisputeException($basis);
                }

                if (! in_array($wants, self::choices($row, $basis['return']), true)) {
                    throw new DisputeException('not_possible', field: 'wants');
                }

                if ($wants === Dispute::PART) {
                    self::mustFit($row, (int) $paisa, 'wants_amount');
                }

                $lines = $wants === Dispute::RETURN && $basis['return'] === null ? OrderReturns::checkLines($row, $lines) : null;
                $dispute = new Dispute;
                $dispute->forceFill([
                    'number' => self::nextNumber(), 'business_id' => $row->business_id, 'seller_order_id' => $row->getKey(), 'source' => $basis['source'],
                    'order_return_id' => $basis['return']?->getKey(), 'complaint_id' => $basis['source'] === Dispute::FROM_COMPLAINT ? $basis['complaint']->getKey() : null,
                    'user_id' => $row->buyer_user_id, 'opened_side' => $side, 'wants' => $wants, 'wants_paisa' => $wants === Dispute::PART ? $paisa : null, 'lines' => $lines,
                    'state' => Dispute::SELLER, 'opened_at' => now(), 'answer_by' => now()->addHours((int) DisputeSettings::get('answer_hours')),
                ])->save();
                self::say($dispute, $side, 'opened', $body, $userId, $paths);

                // The complaint is looked at as a dispute from now on.
                if ($basis['complaint']?->isOpen()) {
                    Complaints::toDispute($basis['complaint'], $dispute->number, $side, $userId);
                }

                self::audit($dispute, 'opened', ['source' => $basis['source'], 'wants' => $wants]);
                DB::afterCommit(fn () => DisputeNotices::opened($dispute));

                return $dispute->refresh();
            }));
        } catch (UniqueConstraintViolationException) {
            throw new DisputeException('one_at_a_time');
        }
    }

    // ------------------------------------------------- before the decision

    /** Words and pictures of the buyer or the seller while nothing is decided. The seller's first ones are their answer: HisabDali's turn. @param list<UploadedFile> $photos */
    public static function write(Dispute $dispute, string $side, string $body, array $photos, ?string $userId): Dispute
    {
        return self::withPhotos($photos, fn (array $paths) => self::move($dispute, [Dispute::SELLER, Dispute::SUPPORT, Dispute::APPEAL], function (Dispute $row) use ($side, $body, $paths, $userId) {
            $answers = $side === Dispute::SELLER && $row->state === Dispute::SELLER;
            $message = self::say($row, $side, $answers ? 'answered' : 'wrote', $body, $userId, $paths);

            if ($answers) {
                self::toSupport($row);
            }

            DB::afterCommit(fn () => DisputeNotices::wrote($row, $message, $answers));
        }));
    }

    /** HisabDali's words, or a note only admins see. @param list<UploadedFile> $photos */
    public static function supportWrites(Dispute $dispute, string $body, array $photos, bool $note, ?string $adminId): Dispute
    {
        return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($dispute, $body, $paths, $note, $adminId) {
            [$row] = self::lock($dispute);
            $message = self::say($row, 'support', $note ? DisputeMessage::NOTE : 'wrote', $body, $adminId, $paths);

            if (! $note) {
                DB::afterCommit(fn () => DisputeNotices::wrote($row, $message));
            }

            return $row;
        }));
    }

    /** The buyer takes it back. */
    public static function withdraw(Dispute $dispute, ?string $userId): Dispute
    {
        return self::move($dispute, [Dispute::SELLER, Dispute::SUPPORT], function (Dispute $row) use ($userId) {
            self::close($row, Dispute::WITHDRAWN, 'withdrawn', 'buyer', $userId);
        });
    }

    /** The seller gives what the buyer wants: final at once, nobody has to decide. */
    public static function give(Dispute $dispute, ?string $userId): Dispute
    {
        return self::move($dispute, [Dispute::SELLER, Dispute::SUPPORT], function (Dispute $row, SellerOrder $order) use ($userId) {
            $row->forceFill([
                'decision' => $row->wants, 'decision_paisa' => (int) $row->wants_paisa, 'decided_side' => 'seller', 'decided_by' => $userId, 'decided_at' => now(),
                'way_back_by' => $row->wants === Dispute::RETURN ? 'seller' : null,
            ])->save();
            self::say($row, 'seller', 'gave', null, $userId);
            self::audit($row, 'gave');
            self::carryOut($row, $order);
        });
    }

    // -------------------------------------------------------- the decision

    /**
     * What HisabDali can decide now. @return list<string>
     */
    public static function decisions(Dispute $dispute): array
    {
        return [...self::choices($dispute->order, $dispute->orderReturn), Dispute::NOTHING];
    }

    /** Who may decide this: one admin permission for goods, another for money. */
    public static function permissionFor(string $decision): string
    {
        return in_array($decision, [Dispute::PART, Dispute::ALL], true) ? 'admin.dispute.money' : 'admin.dispute.decide';
    }

    /**
     * @param  int|null  $paisa  for a part of the price
     * @param  string|null  $wayBackBy  buyer or seller, for goods going back
     *
     * @throws DisputeException
     */
    public static function decide(Dispute $dispute, string $decision, ?int $paisa, ?string $wayBackBy, string $note, string $adminId): Dispute
    {
        return self::move($dispute, [Dispute::SUPPORT, Dispute::APPEAL], function (Dispute $row, SellerOrder $order) use ($decision, $paisa, $wayBackBy, $note, $adminId) {
            $second = $row->state === Dispute::APPEAL;

            if ($second && (string) $row->first_decided_by === $adminId && self::hasOtherAdmin($adminId, $decision)) {
                throw new DisputeException('other_admin');
            }

            if (! in_array($decision, [...self::choices($order, $row->orderReturn), Dispute::NOTHING], true)) {
                throw new DisputeException('not_possible', field: 'decision');
            }

            if ($decision === Dispute::PART) {
                self::mustFit($order, (int) $paisa, 'amount');
            }

            if ($decision === Dispute::RETURN) {
                OrderReturns::checkLines($order, (array) $row->lines, $row->orderReturn);
            }

            $row->forceFill([
                'state' => Dispute::DECIDED, 'decision' => $decision, 'decision_paisa' => $decision === Dispute::PART ? (int) $paisa : 0, 'decision_note' => $note, 'decided_side' => 'support',
                'decided_by' => $adminId, 'decided_at' => now(), 'way_back_by' => $decision === Dispute::RETURN ? ($wayBackBy ?? 'seller') : null, 'decide_by' => null, 'told_late_at' => null,
                'appeal_by' => $second ? $row->appeal_by : now()->addDays((int) DisputeSettings::get('appeal_days')),
            ])->save();
            self::say($row, 'support', $second ? 'decided_again' : 'decided', $note, $adminId);
            self::audit($row, 'decided', ['decision' => $decision, 'paisa' => $row->decision_paisa]);
            DB::afterCommit(fn () => DisputeNotices::decided($row, $second));
            self::finalIfSettled($row, $order);
        });
    }

    /** May this side still appeal? Only against a first decision that goes against it. */
    public static function mayAppeal(Dispute $dispute, string $side): bool
    {
        return $dispute->state === Dispute::DECIDED && $dispute->appeal_side === null && $dispute->appeal_by?->isFuture() && $dispute->{$side.'_agreed_at'} === null && match ($side) {
            'seller' => $dispute->decision !== Dispute::NOTHING,
            default => $dispute->decision !== Dispute::ALL
                && ! ($dispute->decision === $dispute->wants && ($dispute->wants !== Dispute::PART || $dispute->decision_paisa >= (int) $dispute->wants_paisa)),
        };
    }

    /** One side is content with the decision; when nobody is left to appeal it is final. */
    public static function agree(Dispute $dispute, string $side, ?string $userId): Dispute
    {
        return self::move($dispute, [Dispute::DECIDED], function (Dispute $row, SellerOrder $order) use ($side, $userId) {
            if ($row->{$side.'_agreed_at'} !== null) {
                return;
            }

            $row->forceFill([$side.'_agreed_at' => now()])->save();
            self::say($row, $side, 'agreed', null, $userId);
            self::finalIfSettled($row, $order);
        });
    }

    /** Once, by either side, with reasons: somebody else at HisabDali decides again. @param list<UploadedFile> $photos */
    public static function appeal(Dispute $dispute, string $side, string $body, array $photos, ?string $userId): Dispute
    {
        return self::withPhotos($photos, fn (array $paths) => self::move($dispute, [Dispute::DECIDED], function (Dispute $row) use ($side, $body, $paths, $userId) {
            if (! self::mayAppeal($row, $side)) {
                throw new DisputeException('no_appeal');
            }

            $row->forceFill([
                'state' => Dispute::APPEAL, 'appeal_side' => $side, 'appealed_at' => now(), 'first_decision' => $row->decision, 'first_paisa' => $row->decision_paisa, 'first_note' => $row->decision_note,
                'first_decided_by' => $row->decided_by, 'decide_by' => now()->addHours((int) DisputeSettings::get('decide_hours')), 'told_late_at' => null,
            ])->save();
            self::say($row, $side, 'appealed', $body, $userId, $paths);
            self::audit($row, 'appealed', ['side' => $side]);
            DB::afterCommit(fn () => DisputeNotices::appealed($row));
        }));
    }

    // ------------------------------------------- the seller gives it back

    /**
     * The seller gave the money back from one of their accounts: an expense in their books under a heading they choose. A
     * payment written before that never reached the buyer is taken out of the books first.
     *
     * @param  array{account_id: string, category_id: string, paid_on: string, paid_how: string, paid_ref: ?string}  $data
     */
    public static function paid(Business $business, Dispute $dispute, array $data, ?string $userId): Dispute
    {
        return self::move(self::ofBusiness($business, $dispute), [Dispute::PAYING], function (Dispute $row, SellerOrder $order) use ($business, $data, $userId) {
            if (self::written($row)) {
                Vouchers::reverse($row->voucher, (string) __('dispute.books.again', ['number' => $row->number], 'bn'), $userId);
            }

            $stopped = $row->late_at !== null;
            $row->forceFill([
                'state' => Dispute::PAID, 'paid_on' => $data['paid_on'], 'paid_how' => $data['paid_how'], 'paid_ref' => ($data['paid_ref'] ?? null) ?: null, 'paid_at' => now(),
                'confirm_by' => now()->addDays((int) DisputeSettings::get('confirm_days')), 'late_at' => null, 'not_come_at' => null,
                'voucher_id' => self::expense($business, $row, $order, $data['account_id'], $data['category_id'], $data['paid_on'], $userId),
            ])->save();
            self::say($row, 'seller', 'paid', null, $userId);
            self::audit($row, 'paid', ['paisa' => $row->given_paisa, 'how' => $row->paid_how, 'reference' => $row->paid_ref]);
            $stopped && self::shopChanged();
            DB::afterCommit(fn () => DisputeNotices::paid($row));
        });
    }

    /** The provider gave the money back out of what it held: the seller writes it into their own books when they like. */
    public static function writeBooks(Business $business, Dispute $dispute, string $categoryId, ?string $userId): Dispute
    {
        return self::move(self::ofBusiness($business, $dispute), [Dispute::DONE], function (Dispute $row, SellerOrder $order) use ($business, $categoryId, $userId) {
            if (! self::needsBooks($row)) {
                throw new DisputeException('written');
            }

            $row->forceFill(['voucher_id' => self::expense($business, $row, $order, Holds::accountId($business), $categoryId, Carbon::now('Asia/Dhaka')->toDateString(), $userId)])->save();
        });
    }

    /** Money the provider gave back that the seller's books still count as theirs. */
    public static function needsBooks(Dispute $dispute): bool
    {
        return $dispute->state === Dispute::DONE && $dispute->money_by === 'hold' && $dispute->closed_how === 'hold' && ! self::written($dispute);
    }

    /** Its expense is in the seller's books and was not taken back there. */
    public static function written(Dispute $dispute): bool
    {
        return $dispute->voucher_id !== null && ($voucher = $dispute->voucher()->first()) !== null && ! $voucher->isReversed();
    }

    /** The buyer has the money. */
    public static function got(Dispute $dispute, ?string $userId): Dispute
    {
        return self::move($dispute, [Dispute::PAID, Dispute::CHECK], fn (Dispute $row, SellerOrder $order) => self::received($row, $order, 'buyer', 'buyer', $userId));
    }

    /** The buyer says it did not come: HisabDali looks. */
    public static function notCome(Dispute $dispute, string $body, ?string $userId): Dispute
    {
        return self::move($dispute, [Dispute::PAID], function (Dispute $row) use ($body, $userId) {
            $row->forceFill(['state' => Dispute::CHECK, 'not_come_at' => now()])->save();
            self::say($row, 'buyer', 'not_come', $body, $userId);
            self::audit($row, 'not_come');
            DB::afterCommit(fn () => DisputeNotices::notCome($row));
        });
    }

    /** HisabDali looked: the money did reach the buyer, or the seller has to pay (again). */
    public static function checked(Dispute $dispute, bool $came, string $note, string $adminId): Dispute
    {
        return self::move($dispute, [Dispute::CHECK], function (Dispute $row, SellerOrder $order) use ($came, $note, $adminId) {
            if ($came) {
                self::received($row, $order, 'support', 'support', $adminId, $note);

                return;
            }

            $row->forceFill(['state' => Dispute::PAYING, 'pay_by' => now()->addDays((int) DisputeSettings::get('pay_days')), 'confirm_by' => null])->save();
            self::say($row, 'support', 'pay_again', $note, $adminId);
            self::audit($row, 'pay_again');
            DB::afterCommit(fn () => DisputeNotices::mustPay($row, 'again'.$row->messages()->count()));
        });
    }

    // ------------------------------------------------------------- the job

    /**
     * Every quarter of an hour: sellers who did not answer or pay in time, decisions we are late with or nobody appealed
     * against, buyers who are silent, orders that ended some other way. One that fails never stops the others.
     *
     * @return array{passed_on: int, undecided: int, final: int, unpaid: int, silent: int, settled: int}
     */
    public static function run(): array
    {
        return [
            'passed_on' => self::each(fn ($q) => $q->where('state', Dispute::SELLER)->where('answer_by', '<=', now()), function (Dispute $row) {
                self::toSupport($row);
                self::say($row, 'system', 'no_answer', null, null);
                DB::afterCommit(fn () => DisputeNotices::support($row, 'no_answer'));
            }),
            'undecided' => self::each(fn ($q) => $q->whereIn('state', [Dispute::SUPPORT, Dispute::APPEAL])->whereNull('told_late_at')->where('decide_by', '<=', now()), function (Dispute $row) {
                $row->forceFill(['told_late_at' => now()])->save();
                DB::afterCommit(fn () => DisputeNotices::support($row, 'undecided', $row->state));
            }),
            'final' => self::each(fn ($q) => $q->where('state', Dispute::DECIDED)->where('appeal_by', '<=', now()), fn (Dispute $row, SellerOrder $order) => self::carryOut($row, $order)),
            'unpaid' => self::each(fn ($q) => $q->where('state', Dispute::PAYING)->whereNull('late_at')->where('pay_by', '<=', now()), function (Dispute $row) {
                $row->forceFill(['late_at' => now()])->save();
                self::say($row, 'system', 'unpaid', null, null);
                self::audit($row, 'unpaid');
                self::shopChanged();
                DB::afterCommit(fn () => DisputeNotices::unpaid($row));
            }),
            'silent' => self::each(fn ($q) => $q->where('state', Dispute::PAID)->where('confirm_by', '<=', now()), fn (Dispute $row, SellerOrder $order) => self::received($row, $order, 'silent', 'system', null)),
            'settled' => self::each(fn ($q) => $q->whereIn('state', Dispute::UNDECIDED)->whereHas('order', fn ($o) => $o->whereIn('state', SellerOrder::LOST)),
                fn (Dispute $row) => self::close($row, Dispute::DONE, 'settled', 'system', null)),
        ];
    }

    // -------------------------------------------------------------- inside

    private static function finalIfSettled(Dispute $row, SellerOrder $order): void
    {
        if ($row->state === Dispute::DECIDED && ! self::mayAppeal($row, 'buyer') && ! self::mayAppeal($row, 'seller')) {
            self::carryOut($row, $order);
        }
    }

    /** The decision is final: do it. The order's and the dispute's rows are locked. */
    private static function carryOut(Dispute $row, SellerOrder $order): void
    {
        $row->final_at = now();

        if ($row->decision === Dispute::NOTHING) {
            self::close($row, Dispute::DONE, 'nothing', 'system', null);

            return;
        }

        if ($row->decision === Dispute::RETURN) {
            OrderReturns::byDispute($order, $row->orderReturn, (array) $row->lines, $row->complaint?->kind === 'damaged' ? 'damaged' : 'wrong', (string) $row->getKey(), (string) $row->way_back_by,
                now()->addDays((int) DisputeSettings::get('send_days')), (string) __('dispute.return_note', ['number' => $row->number], 'bn'));
            self::close($row, Dispute::DONE, 'return', 'system', null);

            return;
        }

        // Something may have gone back meanwhile: never more than is left.
        $most = self::most($order);
        $paisa = $row->decision === Dispute::ALL ? $most : min($most, $row->decision_paisa);

        if ($paisa < 1) {
            self::close($row, Dispute::DONE, 'settled', 'system', null);

            return;
        }

        $row->given_paisa = $paisa;

        if (! $order->isSold()) {
            // It never reached the buyer: the order ends as one whose goods came back, and all of the money with it.
            $row->forceFill(['money_by' => 'hold'])->save();
            SellerOrders::cameBack($order->business, $order, (string) __('dispute.came_back', ['number' => $row->number], 'bn'), [], null);
            self::close($row, Dispute::DONE, 'came_back', 'system', null);

            return;
        }

        if (Holds::pays($order)) {
            Holds::dispute($order, $paisa);
            // Counted before the commission: the ledger looks at what is left of the order.
            $row->forceFill(['money_by' => 'hold'])->save();
            SellerLedger::disputed($order, (string) $row->getKey(), $row->number, $paisa);
            self::close($row, Dispute::DONE, 'hold', 'system', null);

            return;
        }

        $row->forceFill(['money_by' => 'seller', 'state' => Dispute::PAYING, 'pay_by' => now()->addDays((int) DisputeSettings::get('pay_days'))])->save();
        self::say($row, 'system', 'must_pay', null, null);
        self::audit($row, 'final', ['paisa' => $paisa]);
        DB::afterCommit(fn () => DisputeNotices::mustPay($row));
    }

    /** The money the seller gave back is with the buyer: over, and the commission of it is taken off. */
    private static function received(Dispute $row, SellerOrder $order, string $how, string $side, ?string $userId, ?string $note = null): void
    {
        SellerLedger::disputed($order, (string) $row->getKey(), $row->number, $row->given_paisa);
        self::close($row, Dispute::DONE, $how, $side, $userId, $note);
    }

    private static function close(Dispute $row, string $state, string $how, string $side, ?string $userId, ?string $note = null): void
    {
        $row->forceFill(['state' => $state, 'closed_at' => now(), 'closed_how' => $how])->save();
        self::say($row, $side, 'end_'.$how, $note, $userId);
        self::audit($row, $state === Dispute::WITHDRAWN ? 'withdrawn' : 'done', ['how' => $how, 'paisa' => $row->given_paisa]);
        DB::afterCommit(fn () => DisputeNotices::over($row));
    }

    private static function toSupport(Dispute $row): void
    {
        $row->forceFill(['state' => Dispute::SUPPORT, 'decide_by' => now()->addHours((int) DisputeSettings::get('decide_hours')), 'told_late_at' => null])->save();
    }

    /** The expense "given back to a buyer" in the seller's books. */
    private static function expense(Business $business, Dispute $row, SellerOrder $order, string $accountId, string $categoryId, string $day, ?string $userId): string
    {
        $text = (string) __('dispute.books.note', ['number' => $row->number, 'order' => $order->number], 'bn');

        return (string) CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $day, 'receipt_no' => $row->paid_ref, 'notes' => $text,
            'lines' => [['account_id' => $categoryId, 'amount_paisa' => $row->given_paisa, 'description' => $text]],
            'payments' => [['account_id' => $accountId, 'amount_paisa' => $row->given_paisa]],
        ], $userId)->getKey();
    }

    /** Given back through returns, whoever paid it. */
    private static function returned(SellerOrder $order): int
    {
        return (int) OrderReturn::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->where('state', OrderReturn::DONE)->sum('refund_paisa');
    }

    private static function mustFit(SellerOrder $order, int $paisa, string $field): void
    {
        $most = self::most($order);

        if ($paisa < 1 || $paisa > $most) {
            throw new DisputeException('too_much', ['most' => \App\Modules\Ledger\Support\Money::show($most)], $field);
        }
    }

    /** Is there another active admin who may decide this? Then the first one does not decide the appeal. */
    private static function hasOtherAdmin(string $adminId, string $decision): bool
    {
        $roles = PlatformRoles::rolesFor(self::permissionFor($decision));

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->where('user_id', '!=', $adminId)->get(['user_id', 'roles'])
            ->contains(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [] && User::query()->whereKey($a->user_id)->exists());
    }

    /** The shop shows or hides the seller's products from now on. */
    private static function shopChanged(): void
    {
        PublicListings::forget();
        DB::afterCommit(PublicListings::forget(...));
    }

    private static function ofBusiness(Business $business, Dispute $dispute): Dispute
    {
        return (string) $dispute->business_id === (string) $business->getKey() ? $dispute : throw new DisputeException('state');
    }

    /** Under the order's and the dispute's lock, only from the given states. @param list<string> $from */
    private static function move(Dispute $dispute, array $from, Closure $do): Dispute
    {
        return DB::transaction(function () use ($dispute, $from, $do) {
            [$row, $order] = self::lock($dispute);

            if (! in_array($row->state, $from, true)) {
                throw new DisputeException('state', ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            $do($row, $order);

            return $row->refresh();
        });
    }

    /** @return array{0: Dispute, 1: SellerOrder} */
    private static function lock(Dispute $dispute): array
    {
        $order = self::lockOrder($dispute->seller_order_id);

        return [Dispute::query()->whereKey($dispute->getKey())->lockForUpdate()->firstOrFail(), $order];
    }

    private static function lockOrder(mixed $id): SellerOrder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @param list<string> $paths */
    private static function say(Dispute $row, string $side, string $action, ?string $body, ?string $userId, array $paths = []): DisputeMessage
    {
        $message = new DisputeMessage;
        $message->forceFill([
            'dispute_id' => $row->getKey(), 'message_no' => (int) DisputeMessage::query()->where('dispute_id', $row->getKey())->max('message_no') + 1,
            'side' => $side, 'user_id' => $userId, 'action' => $action, 'body' => filled($body) ? $body : null, 'created_at' => now(),
        ])->save();

        foreach ($paths as $path) {
            (new DisputePhoto)->forceFill(['dispute_id' => $row->getKey(), 'dispute_message_id' => $message->getKey(), 'path' => $path, 'created_at' => now()])->save();
        }

        return $message;
    }

    /** The files are written first; when the rest fails they go again. @param list<UploadedFile> $photos */
    private static function withPhotos(array $photos, Closure $do): Dispute
    {
        try {
            $paths = ComplaintPhotos::store($photos);
        } catch (ComplaintException) {
            throw new DisputeException('photo', field: 'photos');
        }

        try {
            return $do($paths);
        } catch (Throwable $e) {
            ComplaintPhotos::remove($paths);

            throw $e;
        }
    }

    private static function each(Closure $which, Closure $do): int
    {
        $done = 0;

        foreach ($which(Dispute::query())->orderBy('opened_at')->limit((int) DisputeSettings::get('batch'))->get(['id', 'seller_order_id']) as $found) {
            try {
                // Looked at again under the locks: somebody may have acted a moment ago.
                $done += DB::transaction(function () use ($found, $which, $do) {
                    $order = self::lockOrder($found->seller_order_id);
                    $row = $which(Dispute::query()->whereKey($found->getKey()))->lockForUpdate()->first();
                    $row === null || $do($row, $order);

                    return $row === null ? 0 : 1;
                });
            } catch (Throwable $e) {
                Log::warning('disputes.job failed', ['dispute' => (string) $found->getKey(), 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** @param array<string, mixed> $meta */
    private static function audit(Dispute $row, string $action, array $meta = []): void
    {
        Audit::record('commerce.dispute.'.$action, $row, summary: __('dispute.audit.'.$action, ['number' => $row->number], 'bn'), meta: array_filter($meta), business: (string) $row->business_id);
    }

    /** DS-26-000001. */
    private static function nextNumber(): string
    {
        $stem = DisputeSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('disputes.number'))");
        $last = DB::table('disputes')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) DisputeSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
