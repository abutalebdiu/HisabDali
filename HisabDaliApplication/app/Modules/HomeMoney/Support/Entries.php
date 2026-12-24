<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Home\Support\Home;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M52.01 The only writer of the pages "আজকের হিসাব": an expense or an income
 * of a home, always paid at once, through CategoryVouchers; putting one
 * right (Vouchers::correct) and taking one away (Vouchers::reverse) with a
 * reason that is tapped, not thought up. Who may: home.personal.money.manage
 * for every entry, home.personal.money.record for the own ones of the same
 * day. Added by hand (batch 32).
 */
final class Entries
{
    public const EXPENSE = 'expense';

    public const INCOME = 'income';

    public const KINDS = [self::EXPENSE, self::INCOME];

    /** Kinds of vouchers these pages show and take away. */
    public const TYPES = ['expense', 'income', 'account_transfer'];

    public const REASONS = ['wrong', 'twice', 'returned', 'other'];

    /**
     * @param  array{day: string, account_id: string, words: ?string, form_key: string, lines: list<array{heading: ?string, new_heading?: ?string, paisa: int, words?: ?string}>, family_for?: ?string}  $data
     * @return array{0: Voucher, 1: bool} the entry, and whether it is new (false: the same form came twice)
     */
    public static function record(Business $business, string $kind, array $data, ?string $userId, ?UploadedFile $photo = null): array
    {
        return self::withPhoto($business, $photo, function (?string $path) use ($business, $kind, $data, $userId) {
            self::once($data['form_key']);
            $voucher = CategoryVouchers::record($business, $kind, self::input($business, $kind, $data, $userId), $userId);

            if (! $voucher->wasRecentlyCreated) {
                Receipts::drop($path);

                return [$voucher, false];
            }

            Receipts::attach($voucher, $path, $userId);
            self::whose($business, $voucher, $data);

            return [$voucher, true];
        });
    }

    /** Put an entry right: the old one is taken back and a new one stands in its place. */
    public static function change(Voucher $old, array $data, ?string $userId, ?UploadedFile $photo = null): Voucher
    {
        $business = Business::query()->findOrFail($old->business_id);

        return self::withPhoto($business, $photo, function (?string $path) use ($business, $old, $data, $userId) {
            self::once($data['form_key']);
            $old = Voucher::withoutGlobalScope('business')->whereKey($old->getKey())->lockForUpdate()->firstOrFail();

            if (! $old->isPosted()) {
                $same = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('ref_voucher_id', $old->getKey())->where('client_uuid', $data['form_key'])->first();
                Receipts::drop($path);

                return $same ?? throw new HomeMoneyException('gone');
            }

            if (! self::mayChange($old) || ! self::simple($old)) {
                throw new HomeMoneyException('not_yours');
            }

            $kind = (string) $old->voucher_type;
            [$header, $lines] = CategoryVouchers::build($kind, self::input($business, $kind, $data + ['receipt_no' => $old->metaValue('receipt_no')], $userId));
            $new = Vouchers::correct($old, (string) __('home_money.reasons_said.put_right', [], 'bn'), $header, $lines, $userId);
            Receipts::move($old, $new);
            Receipts::attach($new, $path, $userId);
            self::whose($business, $new, $data);

            return $new;
        });
    }

    public static function undo(Voucher $voucher, string $why, ?string $words, ?string $userId): Voucher
    {
        if (! self::mayChange($voucher)) {
            throw new HomeMoneyException('not_yours');
        }

        $words = Str::squish((string) $words);
        $reason = $why === 'other' && $words !== '' ? __('home_money.reasons_said.other_words', ['words' => $words], 'bn') : __('home_money.reasons_said.'.$why, [], 'bn');

        return Vouchers::reverse($voucher, (string) $reason, $userId);
    }

    /** May the signed-in person take this entry away (and, when it is simple, put it right)? */
    public static function mayChange(Voucher $voucher): bool
    {
        if (! $voucher->isPosted() || ! in_array($voucher->voucher_type, self::TYPES, true) || $voucher->metaValue('activity_id') !== null
            || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('home.personal.money.manage')
            || (Access::allows('home.personal.money.record') && (string) $voucher->created_by === (string) Auth::id()
                && $voucher->created_at?->timezone('Asia/Dhaka')->isSameDay(now('Asia/Dhaka')));
    }

    /** Written like the form here writes: headings and one account, nobody owed, nothing another page keeps. Others are put right where they were made. */
    public static function simple(Voucher $voucher): bool
    {
        $lines = $voucher->lines;

        return in_array($voucher->voucher_type, self::KINDS, true) && (int) $voucher->total_paisa === (int) $voucher->paid_paisa
            && $voucher->party_id === null && $voucher->operation_id === null && $voucher->asset_id === null
            && $lines->where('line_kind', VoucherLine::PAYMENT)->count() === 1
            && $lines->whereNotIn('line_kind', [VoucherLine::ACCOUNT, VoucherLine::PAYMENT])->isEmpty()
            && $lines->every(fn (VoucherLine $l) => $l->operation_id === null && $l->asset_id === null)
            && array_diff(array_keys((array) $voucher->meta), ['receipt_no']) === [];
    }

    /** In a family: the member whose cost it is, or null = common (or not marked). */
    public static function memberOf(?Voucher $voucher): ?string
    {
        $marks = 'App\\Modules\\Family\\Models\\FamilyMark';

        return $voucher === null || ! class_exists($marks) ? null : $marks::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($voucher->getKey())?->member_id;
    }

    /** The account last written with, else cash. */
    public static function lastAccount(Business $business, ?string $userId): ?string
    {
        $accounts = array_column(HomeBook::accounts($business), 'account');
        $ids = array_map(fn ($a) => (string) $a->getKey(), $accounts);
        $last = VoucherLine::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('line_kind', VoucherLine::PAYMENT)
            ->whereIn('voucher_id', Voucher::withoutGlobalScope('business')->select('id')->where('business_id', $business->getKey())->whereIn('voucher_type', self::KINDS)->where('created_by', $userId))
            ->latest('created_at')->value('account_id');

        return in_array((string) $last, $ids, true) ? (string) $last : ($ids[0] ?? null);
    }

    // ------------------------------------------------------------------ inside

    /** What CategoryVouchers takes; an own heading is made here. */
    private static function input(Business $business, string $kind, array $data, ?string $userId): array
    {
        $lines = [];

        foreach ($data['lines'] as $line) {
            $own = Str::squish((string) ($line['new_heading'] ?? ''));
            $heading = $own !== '' ? (string) Tiles::own($business, $kind, $own, $userId)->getKey() : ($line['heading'] ?? null);

            if ($heading === null || $heading === '') {
                throw new HomeMoneyException('heading', field: 'heading');
            }

            $lines[] = ['account_id' => $heading, 'amount_paisa' => $line['paisa'], 'description' => $line['words'] ?? null];
        }

        return [
            'voucher_date' => $data['day'], 'notes' => $data['words'] ?? null, 'receipt_no' => $data['receipt_no'] ?? null, 'client_uuid' => $data['form_key'],
            'lines' => $lines, 'payments' => [['account_id' => $data['account_id'], 'amount_paisa' => array_sum(array_column($lines, 'amount_paisa'))]],
        ];
    }

    /** In a family: whose cost it is (part F, M53.02). Without the choice in the form the entry counts as common. */
    private static function whose(Business $business, Voucher $voucher, array $data): void
    {
        $marks = 'App\\Modules\\Family\\Support\\FamilyCosts';

        if (array_key_exists('family_for', $data) && $voucher->voucher_type === self::EXPENSE && Home::isFamily($business) && class_exists($marks)) {
            $marks::mark($voucher, $data['family_for']);
        }
    }

    /** Two presses of one form: one after the other, so the second finds what the first wrote. */
    private static function once(string $formKey): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['home_money.'.$formKey]);
    }

    /** @template T @param callable(?string): T $do @return T */
    private static function withPhoto(Business $business, ?UploadedFile $photo, callable $do): mixed
    {
        $path = Receipts::keep($photo, (string) $business->getKey());

        try {
            return DB::transaction(fn () => $do($path));
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    /** The person's words for a refusal, and the field to show them at; null for a fault of ours. @return ?array{0: string, 1: string} */
    public static function told(Throwable $e): ?array
    {
        if ($e instanceof HomeMoneyException) {
            return [$e->getMessage(), $e->field];
        }

        $message = Vouchers::message($e);

        return $message === null ? null : [$message, $e instanceof VoucherException && in_array($e->field(), ['voucher_date', 'fund_id'], true) ? 'day' : 'amount'];
    }
}
