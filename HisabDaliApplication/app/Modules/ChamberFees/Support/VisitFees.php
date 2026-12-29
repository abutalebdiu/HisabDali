<?php

namespace App\Modules\ChamberFees\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M76.02 The fee of a visit: one for a serial while it stands. The only
 * writer of chamber_fees. That somebody comes to a doctor is health data, so
 * the voucher (chamber_fee) has no party and no name, and the change log
 * says the serial and nothing of the sum. A visit nothing was taken for has
 * a row and a receipt, but no voucher. A fee that is not taken yet is no
 * debt in the books. Added by hand (batch 44).
 */
final class VisitFees
{
    /** Why a fee is taken back on our own page: a fixed list, its words go into the books. */
    public const UNDO = ['wrong_sum', 'wrong_serial', 'wrong_day', 'given_back', 'other'];

    /**
     * @param  array{kind: string, paisa: int, less?: int, why?: ?string, day: string, account_id?: ?string, form_key: string}  $data  paisa = the whole fee, less = what is let go of it
     * @param  bool  $mayLess  may let go as much as he likes (fee.manage); else only the percent the owner set
     *
     * @throws ChamberException|VoucherException|PostingException serial_state, taken, day_later, no_sum, changed, less_over, less_why, less_much, account
     */
    public static function take(Business $business, ChamberSerial $serial, array $data, string $userId, bool $mayLess = false): ChamberFee
    {
        return DB::transaction(function () use ($business, $serial, $data, $userId, $mayLess) {
            ChamberSettings::lock($business);

            if (($before = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $before;
            }

            $serial = ChamberSerial::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($serial->getKey())->lockForUpdate()->first() ?? throw self::no('serial_state');
            in_array($serial->state, [ChamberSerial::CANCELLED, ChamberSerial::ABSENT], true) && throw self::no('serial_state');
            self::of($serial) !== null && throw self::no('taken', ['serial' => $serial->label()]);
            $data['day'] > ChamberSettings::today() && throw self::no('day_later', [], 'day');
            in_array($data['kind'], ChamberFeeRate::KINDS, true) || throw self::no('kind', [], 'kind');
            [$gross, $less] = [(int) $data['paisa'], (int) ($data['less'] ?? 0)];
            // What hangs in the chamber is what is taken; without a list the desk writes the sum.
            $rate = FeeRates::on($business, self::priceDay($serial), $serial->place_id)[$data['kind']];
            $rate === null && $gross < 1 && throw self::no('no_sum', [], 'taken');
            $rate !== null && $rate->amount_paisa !== $gross && throw self::no('changed', ['sum' => Money::show($rate->amount_paisa)], 'kind');
            ($less < 0 || $less > $gross) && throw self::no('less_over', ['sum' => Money::show($gross)], 'taken');
            $why = $less > 0 ? ($data['why'] ?? null) : null;
            $less > 0 && ! $mayLess && $less * 100 > $gross * VisitFeeSettings::lessPercent($business) && throw self::no('less_much', [], 'taken');
            $less > 0 && ! in_array($why, ChamberFee::WHY, true) && throw self::no('less_why', [], 'why');
            $paid = $gross - $less;
            $paid > 0 && blank($data['account_id'] ?? null) && throw self::no('account', [], 'account_id');

            $id = (string) Str::uuid();
            $voucher = $paid === 0 ? null : Vouchers::create($business, 'chamber_fee', ['voucher_date' => $data['day'], 'meta' => ['chamber_fee_id' => $id]], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $data['account_id'], 'side' => 'debit', 'amount_paisa' => $paid],
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, ChamberFeeType::INCOME)->getKey(), 'side' => 'credit', 'amount_paisa' => $paid, 'operation_id' => Places::operation($business, $serial->place_id)],
            ], $userId);
            $fee = (new ChamberFee)->forceFill([
                'id' => $id, 'business_id' => $business->getKey(), 'serial_id' => $serial->getKey(), 'number' => 1 + (int) self::query($business)->max('number'), 'kind' => $data['kind'], 'day' => $data['day'],
                'gross_paisa' => $gross, 'less_paisa' => $less, 'why' => $why, 'paid_paisa' => $paid, 'account_id' => $paid === 0 ? null : $data['account_id'], 'voucher_id' => $voucher?->getKey(), 'form_key' => $data['form_key'], 'created_by' => $userId,
            ]);
            $fee->save();
            Audit::record('health.chamber.fee.taken', $fee, summary: __('chamber_fees.audit.taken', ['serial' => $serial->plain('bn'), 'receipt' => $fee->receiptLabel('bn')], 'bn'), meta: array_filter(['day' => $data['day'], 'less' => $less > 0]), business: $business);

            return $fee->setRelation('serial', $serial)->setRelation('voucher', $voucher);
        });
    }

    /** Somebody without a serial: he gets the next one of today and pays, in one press. @param array<string, mixed> $data as take(), with place, sitting and sure for Serials::give @throws ChamberException|VoucherException|PostingException */
    public static function walkIn(Business $business, array $data, string $userId, bool $mayLess = false): ChamberFee
    {
        return DB::transaction(function () use ($business, $data, $userId, $mayLess) {
            ChamberSettings::lock($business);

            return self::query($business)->where('form_key', $data['form_key'])->first()
                ?? self::take($business, Serials::give($business, array_filter(['place' => $data['place'] ?? null, 'sitting' => $data['sitting'] ?? null, 'sure' => $data['sure'] ?? null], fn ($v) => $v !== null) + ['day' => ChamberSettings::today(), 'kind' => $data['kind'], 'form_key' => $data['form_key']], $userId), ['day' => ChamberSettings::today()] + $data, $userId, $mayLess);
        });
    }

    /** All of it was wrong, or the money was given back. @throws ChamberException|VoucherException|PostingException undone */
    public static function undo(ChamberFee $fee, string $why, string $userId): void
    {
        DB::transaction(function () use ($fee, $why, $userId) {
            ChamberSettings::lock((string) $fee->business_id);
            $fee->refresh();
            $fee->stands() || throw self::no('undone');
            $words = (string) __('chamber_fees.undo_why.'.$why, [], 'bn');

            if ($fee->voucher_id === null) {
                self::undone($fee, ['reason' => $words]);
            } else {
                // The row goes with its voucher (VisitFeeKeeper), from whatever page that is taken back.
                Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($fee->voucher_id), $words, $userId);
                $fee->refresh();
            }
        });
    }

    /** @param array<string, mixed> $meta */
    public static function undone(ChamberFee $fee, array $meta = []): void
    {
        if ($fee->stands()) {
            $fee->forceFill(['undone_at' => now()])->save();
            Audit::record('health.chamber.fee.undone', $fee, summary: __('chamber_fees.audit.undone', ['serial' => $fee->serial?->plain('bn') ?? '', 'receipt' => $fee->receiptLabel('bn')], 'bn'), meta: $meta, business: (string) $fee->business_id);
        }
    }

    /** What was taken for this serial, or null. */
    public static function of(ChamberSerial $serial): ?ChamberFee
    {
        return ChamberFee::query()->withoutGlobalScope('business')->where('serial_id', $serial->getKey())->standing()->first();
    }

    /** For a list, in one query. @param list<string> $serialIds @return array<string, ChamberFee> by serial */
    public static function ofMany(Business $business, array $serialIds): array
    {
        return $serialIds === [] ? [] : self::query($business)->standing()->whereIn('serial_id', $serialIds)->with(['account', 'serial'])->get()->keyBy(fn (ChamberFee $f) => (string) $f->serial_id)->all();
    }

    /** @return Builder<ChamberFee> */
    public static function query(Business $business): Builder
    {
        return ChamberFee::query()->withoutGlobalScope('business')->where('chamber_fees.business_id', $business->getKey());
    }

    public static function find(Business $business, ?string $id): ?ChamberFee
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->with(['serial', 'account', 'voucher', 'writer'])->find($id) : null;
    }

    public static function ofVoucher(Voucher $voucher): ?ChamberFee
    {
        return $voucher->voucher_type !== 'chamber_fee' ? null : ChamberFee::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }

    /** Serials without a fee: of the last days those that are done, of today also who is still here. @return Builder<ChamberSerial> */
    public static function unpaid(Business $business, string $from, string $until, bool $doneOnly = true, ?string $place = null): Builder
    {
        return ChamberSerial::query()->withoutGlobalScope('business')->where('chamber_serials.business_id', $business->getKey())->whereBetween('chamber_serials.day', [$from, $until])->when($place, fn (Builder $q) => $q->where('chamber_serials.place_id', $place))
            ->whereIn('chamber_serials.state', $doneOnly ? [ChamberSerial::DONE] : [ChamberSerial::DONE, ChamberSerial::IN, ChamberSerial::WAITING])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('chamber_fees as f')->whereColumn('f.serial_id', 'chamber_serials.id')->whereNull('f.undone_at'));
    }

    /**
     * The kind of fee the form starts with: the one of the serial, or by the
     * days since the last visit where the owner wrote a rule. Only while
     * patients may be kept; the desk can always choose another one.
     *
     * @return array{kind: string, last: ?string} last = the day of the last visit
     */
    public static function propose(Business $business, ChamberSerial $serial): array
    {
        $kind = (string) $serial->kind;
        $last = $serial->patient_id === null || ! PatientGate::open($business) ? null : ChamberSerial::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('patient_id', $serial->patient_id)
            ->where('state', ChamberSerial::DONE)->where('day', '<', $serial->day->toDateString())->max('day');

        if ($last === null) {
            return ['kind' => $kind, 'last' => null];
        }

        $last = substr((string) $last, 0, 10);
        $days = (int) CarbonImmutable::parse($last)->diffInDays(CarbonImmutable::parse($serial->day->toDateString()));
        $rates = FeeRates::on($business, self::priceDay($serial), $serial->place_id);
        $within = fn (string $k) => $rates[$k]?->within_days;
        // Later than the rule of showing a report says: a visit like others.
        $kind === 'report' && $within('report') !== null && $days > $within('report') && $kind = 'old';

        if ($kind !== 'report' && $within('old') !== null) {
            $kind = $days > $within('old') ? 'new' : 'old';
        }

        return ['kind' => $kind, 'last' => $last];
    }

    /** The list of which day counts for a visit: that of the visit itself, also when the money comes later; paid ahead, that of today. */
    public static function priceDay(?ChamberSerial $serial): string
    {
        return $serial === null ? ChamberSettings::today() : min($serial->day->toDateString(), ChamberSettings::today());
    }

    /** What was taken by whom and where it went on a day. @return list<array{name: string, account: string, n: int, paisa: int}> */
    public static function takings(Business $business, string $day, ?string $place = null): array
    {
        return self::query($business)->when($place, fn (Builder $q) => $q->whereIn('serial_id', ChamberSerial::query()->withoutGlobalScope('business')->where('place_id', $place)->select('id')))->standing()->where('day', $day)->where('paid_paisa', '>', 0)->with(['writer', 'account'])->get()->toBase()->groupBy(fn (ChamberFee $f) => $f->created_by.'|'.$f->account_id)
            ->map(fn (Collection $c) => ['name' => (string) $c->first()->writer?->name, 'account' => (string) $c->first()->account?->optionLabel(), 'n' => $c->count(), 'paisa' => (int) $c->sum('paid_paisa')])->sortByDesc('paisa')->values()->all();
    }

    /** M01.05: the owner's account is deleted and the business closed with it: which serial paid what goes; vouchers and ledger stay, without a name. */
    public static function forget(string $userId): void
    {
        DB::table('chamber_fees')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'chamber_fees');
    }
}
