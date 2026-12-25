<?php

namespace App\Modules\RentTaxes\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentTaxes\Models\RentTax;
use App\Modules\RentTaxes\Models\RentTaxPart;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M55.06 The only writer of rent_taxes and rent_tax_parts. Days and sums are
 * what the person reads on the paper of the office: nothing is worked out,
 * no rate is known here. "দিয়েছি" writes an expense with the house on it;
 * whether a part is paid is read from that entry. The change log names kind
 * and year, never a sum, an office or a number. Added by hand (batch 34).
 */
final class Taxes
{
    /** Holding tax and land tax have a heading of their own; the rest are other expenses. */
    public const HEADINGS = ['holding' => ['5983'], 'land' => ['5983'], 'licence' => ['5290'], 'insurance' => ['5290'], 'other' => ['5290']];

    public static function query(Business $business): Builder
    {
        return RentTax::query()->withoutGlobalScope('business')->where('rent_taxes.business_id', $business->getKey())->with(['house', 'parts.voucher']);
    }

    /** All, those with something to pay first, by the next day. @return Collection<int, RentTax> */
    public static function all(Business $business, ?string $houseId = null): Collection
    {
        return self::query($business)->when($houseId !== null, fn ($q) => $q->where('house_id', $houseId))->orderByDesc('created_at')->get()
            ->sortBy(function (RentTax $t) {
                $open = $t->parts->reject(fn (RentTaxPart $p) => $p->isPaid());

                return $open->isEmpty() ? '9' : ($open->min(fn (RentTaxPart $p) => $p->due_on?->toDateString() ?? '8') ?? '8');
            })->values();
    }

    /** Parts to pay, late ones first. @param Collection<int, RentTax> $taxes @return Collection<int, RentTaxPart> */
    public static function toPay(Collection $taxes): Collection
    {
        return $taxes->flatMap(fn (RentTax $t) => $t->parts->reject(fn (RentTaxPart $p) => $p->isPaid())->map(fn (RentTaxPart $p) => $p->setRelation('tax', $t)))
            ->sortBy(fn (RentTaxPart $p) => ($p->due_on?->toDateString() ?? '9').$p->no)->values();
    }

    public static function part(Business $business, string $id): ?RentTaxPart
    {
        return Str::isUuid($id) ? RentTaxPart::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['tax.house', 'voucher.lines'])->find($id) : null;
    }

    /**
     * @param  array<string, mixed>  $data  house_id, kind, year, office, number, words, form_key, parts (no => [due_on, paisa])
     *
     * @throws RentException house, parts
     */
    public static function add(Business $business, array $data, string $userId): RentTax
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            RentSettings::lock($business);
            $key = strtolower((string) ($data['form_key'] ?? '')) ?: null;
            $had = $key === null ? null : self::query($business)->where('form_key', $key)->first();

            if ($had !== null) {
                return $had;
            }

            $row = new RentTax;
            $row->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'form_key' => $key]);
            self::fill($business, $row, $data);
            $row->save();
            self::parts($row, $data['parts'] ?? []);
            self::log('created', $row);

            return $row->load('parts');
        });
    }

    /** Parts that are paid stay as they are. @param array<string, mixed> $data as for add() @throws RentException house, parts, house_paid */
    public static function update(RentTax $tax, array $data): RentTax
    {
        return DB::transaction(function () use ($tax, $data) {
            [$business, $row] = self::fresh($tax);
            $old = (string) $row->house_id;
            self::fill($business, $row, $data);
            $old !== (string) $row->house_id && $row->parts()->with('voucher')->get()->contains(fn (RentTaxPart $p) => $p->isPaid()) && throw self::no('house_paid', 'house_id');
            $fields = array_values(array_diff(array_keys($row->getDirty()), ['data_enc']));
            $row->isDirty() && $row->save();
            self::parts($row, $data['parts'] ?? []);
            self::log('updated', $row, ['fields' => $fields]);

            return $row->load('parts');
        });
    }

    /** Written by mistake: only while no part is paid. @throws RentException paid_remove */
    public static function remove(RentTax $tax): void
    {
        DB::transaction(function () use ($tax) {
            [, $row] = self::fresh($tax);
            $row->parts()->with('voucher')->get()->contains(fn (RentTaxPart $p) => $p->isPaid()) && throw self::no('paid_remove');
            self::log('removed', $row);
            $row->delete();
        });
    }

    /**
     * "দিয়েছি": an expense with the house, for the sum that was really paid (with a fine or a rebate).
     *
     * @param  array<string, mixed>  $data  paisa, day, account_id, receipt_no, words, form_key
     *
     * @throws RentException paid, heading, account
     */
    public static function pay(RentTaxPart $part, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        $business = Business::query()->findOrFail($part->business_id);

        try {
            $path = Receipts::keep($photo, (string) $business->getKey());
        } catch (HomeMoneyException) {
            throw self::no('photo', 'photo');
        }

        try {
            return DB::transaction(function () use ($business, $part, $data, $userId, $path) {
                [, $tax] = self::fresh($part->tax);
                $row = RentTaxPart::query()->withoutGlobalScope('business')->with('voucher')->whereKey($part->getKey())->lockForUpdate()->firstOrFail();
                $key = strtolower((string) $data['form_key']);

                if ($row->isPaid()) {
                    Receipts::drop($path);

                    return $row->voucher->client_uuid === $key ? $row->voucher : throw self::no('paid');
                }

                $heading = Headings::firstOf($business, self::HEADINGS[$tax->kind], ['5983']) ?? throw self::no('heading');
                array_key_exists((string) $data['account_id'], MoneyAccounts::options()) || throw self::no('account', 'account_id');
                $words = trim(__('rent_taxes.voucher_words', ['what' => __('rent_taxes.options.kind.'.$tax->kind, [], 'bn'), 'year' => $tax->year, 'n' => $row->no], 'bn').(filled($data['words'] ?? null) ? ', '.$data['words'] : ''));
                $voucher = CategoryVouchers::record($business, 'expense', [
                    'voucher_date' => $data['day'], 'asset_id' => (string) $tax->house_id, 'notes' => mb_substr($words, 0, 500), 'receipt_no' => $data['receipt_no'] ?? null, 'client_uuid' => $key,
                    'lines' => [['account_id' => $heading, 'amount_paisa' => (int) $data['paisa'], 'asset_id' => (string) $tax->house_id, 'description' => (string) __('rent_taxes.options.kind.'.$tax->kind, [], 'bn')]],
                    'payments' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]],
                ], $userId);
                // A key that was used for another entry (the same form after it was taken back).
                $voucher->wasRecentlyCreated || throw self::no('again');
                Receipts::attach($voucher, $path, $userId);
                $row->forceFill(['voucher_id' => $voucher->getKey()])->save();
                self::log('paid', $tax, ['part' => $row->no, 'voucher' => $voucher->number]);

                return $voucher;
            });
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    /** Taken back: the part waits again. @throws RentException not_paid */
    public static function undo(RentTaxPart $part, string $why, string $userId): void
    {
        VoucherAccess::assertMayTakeBack();
        DB::transaction(function () use ($part, $why, $userId) {
            self::fresh($part->tax);
            $row = RentTaxPart::query()->withoutGlobalScope('business')->with('voucher')->whereKey($part->getKey())->lockForUpdate()->firstOrFail();
            $row->isPaid() || throw self::no('not_paid');
            Vouchers::reverse($row->voucher, (string) __('rent_costs.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** Vouchers::correct, from whatever page: the part is paid with the new entry now, and the picture goes along. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        if (RentTaxPart::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->update(['voucher_id' => $new->getKey()]) > 0) {
            Receipts::move($old, $new);
        }
    }

    /** M01.05: the owner's account is deleted and the business closed with it: offices, numbers, words and sums go; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('rent_taxes')->whereIn('business_id', clone $closed)->update(['data_enc' => null]);
        DB::table('rent_tax_parts')->whereIn('business_id', clone $closed)->update(['data_enc' => null]);
    }

    /** The year after this one, as it is written: 2026-27 to 2027-28, 1433 to 1434; else the same words. */
    public static function nextYear(string $year): string
    {
        $year = (string) BanglaInput::digits($year);

        return match (1) {
            preg_match('/^(\d{4})\s*-\s*(\d{2})$/', $year, $m) => ((int) $m[1] + 1).'-'.str_pad((string) (((int) $m[2] + 1) % 100), 2, '0', STR_PAD_LEFT),
            preg_match('/^(\d{4})\s*-\s*(\d{4})$/', $year, $m) => ((int) $m[1] + 1).'-'.((int) $m[2] + 1),
            preg_match('/^\d{4}$/', $year) => (string) ((int) $year + 1),
            default => $year,
        };
    }

    // ------------------------------------------------------------------ inside

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, RentTax $row, array $data): void
    {
        $data = Houses::clean($data);
        $house = Houses::find($business, $data['house_id'] ?? null) ?? throw self::no('house', 'house_id');
        $row->forceFill(['house_id' => $house->getKey(), 'kind' => $data['kind'], 'year' => (string) BanglaInput::digits((string) $data['year'])]);
        $packed = Houses::pack(array_intersect_key($data, array_flip(RentTax::HIDDEN)));
        // The same words in a new envelope are no change.
        $packed === $row->data || $row->data = $packed;
    }

    /** @param array<int, array{due_on: ?string, paisa: ?int}> $given by number */
    private static function parts(RentTax $tax, array $given): void
    {
        $have = $tax->parts()->with('voucher')->get()->keyBy('no');
        $left = 0;

        for ($no = 1; $no <= RentTax::PARTS; $no++) {
            $part = $have->get($no);
            $day = $given[$no]['due_on'] ?? null;
            $paisa = $given[$no]['paisa'] ?? null;

            if ($part?->isPaid()) {
                $left++;

                continue;
            }
            if ($day === null && $paisa === null) {
                $part?->delete();

                continue;
            }

            $left++;
            $part ??= (new RentTaxPart)->forceFill(['business_id' => $tax->business_id, 'tax_id' => $tax->getKey(), 'no' => $no]);

            // Another day: the notices begin again.
            if ($part->due_on?->toDateString() !== $day) {
                $part->forceFill(['due_on' => $day, 'told_first_at' => null, 'told_second_at' => null, 'told_late_at' => null]);
            }

            $packed = Houses::pack(['paisa' => $paisa]);
            $packed === $part->data || $part->data = $packed;
            $part->isDirty() && $part->save();
        }

        $left > 0 || throw self::no('parts', 'parts');
    }

    /** The row again under the lock of the landlord. @return array{0: Business, 1: RentTax} */
    private static function fresh(RentTax $tax): array
    {
        $business = Business::query()->findOrFail($tax->business_id);
        RentSettings::lock($business);

        return [$business, RentTax::query()->withoutGlobalScope('business')->whereKey($tax->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function no(string $reason, string $field = 'form'): RentException
    {
        return new RentException($reason, [], $field, 'rent_taxes');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RentTax $tax, array $meta = []): void
    {
        Audit::record('home.rent.tax.'.$what, $tax, summary: __('rent_taxes.audit.'.$what, [], 'bn'), meta: $meta, business: (string) $tax->business_id);
    }
}
