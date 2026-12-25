<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentMessage;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M55.03 A receipt or a reminder to a tenant by SMS, paid from the SMS the
 * landlord bought (M22). Off until he switches it on, only to who said yes, in
 * the hours of the day, a receipt once and a reminder once a day, and only
 * after he saw the words and pressed. Nothing goes by itself. Pattern:
 * MessMoney\Support\AccountSms. Added by hand (batch 34).
 */
final class RentSms
{
    public const PURPOSE = 'rent_account';

    public static function on(Business $business, string $kind): bool
    {
        return (bool) RentSettings::of($business)[$kind === RentMessage::RECEIPT ? 'sms_receipt' : 'sms_remind'];
    }

    public static function agreed(Business $business, string $partyId): bool
    {
        return DB::table('rent_sms_yes')->where('business_id', $business->getKey())->where('party_id', $partyId)->exists();
    }

    /** The tenant said yes, or no more. */
    public static function agree(RentTenancy $tenancy, bool $yes, string $userId): void
    {
        $now = self::rows($tenancy)->exists();

        if ($yes === $now) {
            return;
        }

        $yes ? DB::table('rent_sms_yes')->insertOrIgnore(['id' => (new RentMessage)->newUniqueId(), 'business_id' => $tenancy->business_id, 'party_id' => $tenancy->party_id, 'agreed_on' => RentSettings::today(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) : self::rows($tenancy)->delete();
        Audit::record('home.rent.sms.'.($yes ? 'yes' : 'no'), $tenancy, summary: __('rent_bills.audit.sms_'.($yes ? 'yes' : 'no'), ['unit' => $tenancy->unit?->fullLabel()], 'bn'), business: (string) $tenancy->business_id);
    }

    /** Words of a receipt, short: an SMS in Bangla holds few letters. */
    public static function receipt(Business $business, Voucher $voucher, RentTenancy $tenancy): string
    {
        $months = array_values(array_filter((array) (((array) $voucher->meta)['for'] ?? []), fn ($m) => preg_match('/^\d{4}-\d\d$/', (string) $m) === 1));

        return self::inLanguage($business, fn () => trim((string) __('rent_bills.sms.receipt', ['unit' => $tenancy->unit->fullLabel(), 'sum' => self::sum((int) $voucher->total_paisa), 'date' => SheetList::date(Taking::day($voucher)), 'after' => self::left(Taking::after($voucher, $tenancy)), 'for' => $months === [] ? '' : ' ('.collect($months)->map(fn (string $m) => __('mess.months.'.(int) substr($m, 5, 2)))->implode(', ').')'])));
    }

    public static function reminder(Business $business, RentTenancy $tenancy, int $due): string
    {
        return self::inLanguage($business, fn () => (string) __('rent_bills.sms.reminder', ['unit' => $tenancy->unit->fullLabel(), 'sum' => self::sum($due)]));
    }

    /** Why no SMS can go now, or null: off, not_agreed, no_mobile, told, hours, nothing. */
    public static function block(Business $business, RentTenancy $tenancy, string $kind, ?Voucher $voucher = null): ?string
    {
        return match (true) {
            ! self::on($business, $kind) => 'off',
            BusinessSms::normalizeMobile($tenancy->party?->mobile) === null || ! $tenancy->party->canGetSms() => 'no_mobile',
            ! self::agreed($business, (string) $tenancy->party_id) => 'not_agreed',
            $kind === RentMessage::RECEIPT && ($voucher === null || ! $voucher->isPosted()) => 'nothing',
            $kind === RentMessage::REMINDER && RentBooks::due($tenancy) <= 0 => 'nothing',
            self::told($business, $tenancy, $kind, $voucher) => 'told',
            ! self::open() => 'hours',
            default => null,
        };
    }

    /** What it takes from the SMS that were bought. @return array<string, mixed> */
    public static function preview(Business $business, RentTenancy $tenancy, string $body): array
    {
        return BusinessSms::preview($business, [[(string) $tenancy->party?->mobile, $body]]);
    }

    /** @throws RentException sms_* */
    public static function send(Business $business, RentTenancy $tenancy, string $kind, ?Voucher $voucher, string $userId): bool
    {
        ($why = self::block($business, $tenancy, $kind, $voucher)) === null || throw new RentException('sms_'.$why, $why === 'hours' ? self::hourWords() : [], 'form', 'rent_bills');
        $body = $kind === RentMessage::RECEIPT ? self::receipt($business, $voucher, $tenancy) : self::reminder($business, $tenancy, RentBooks::due($tenancy));
        self::preview($business, $tenancy, $body)['enough'] || throw new RentException('sms_balance', [], 'form', 'rent_bills');
        $id = (new RentMessage)->newUniqueId();

        // Only the press that took the row sends it.
        if (DB::table('rent_messages')->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'party_id' => $tenancy->party_id, 'kind' => $kind, 'voucher_id' => $voucher?->getKey(), 'day' => RentSettings::today(), 'state' => RentMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
            throw new RentException('sms_told', [], 'form', 'rent_bills');
        }

        $row = RentMessage::query()->withoutGlobalScope('business')->findOrFail($id);

        try {
            $message = BusinessSms::send($business, (string) $tenancy->party->mobile, $body, self::PURPOSE, $tenancy->party, $row, $userId);
        } catch (Throwable $e) {
            Log::warning('rent_account sms failed', ['id' => $id, 'error' => $e->getMessage()]);
            $row->forceFill(['state' => RentMessage::FAILED])->save();

            return false;
        }

        if ($message->status === SmsMessage::NO_BALANCE) {
            // Nothing went out: it can be tried again when there are SMS.
            $row->delete();

            throw new RentException('sms_balance', [], 'form', 'rent_bills');
        }

        $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
        $row->forceFill(['state' => $ok ? RentMessage::SENT : RentMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();
        Audit::record('home.rent.sms.'.$kind, $tenancy, summary: __('rent_bills.audit.sms_'.$kind, ['unit' => $tenancy->unit?->fullLabel()], 'bn'), meta: ['sent' => $ok], business: $business);

        return $ok;
    }

    /** Is it an hour in which people get SMS? */
    public static function open(): bool
    {
        [$from, $until] = self::hours();
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** @return array{0: int, 1: int} */
    public static function hours(): array
    {
        return (array) config('hisabdali.rent.sms_hours', [9, 20]);
    }

    /** @return array{from: string, until: string} as people say them */
    public static function hourWords(): array
    {
        [$from, $until] = self::hours();

        return ['from' => Display::number($from), 'until' => Display::number($until > 12 ? $until - 12 : $until)];
    }

    /** May the reader of the list of SMS not see what a tenant paid or owes (SmsMessage::shownBody)? */
    public static function veiled(): bool
    {
        return ! Access::allows('home.rent.bill.view');
    }

    // ------------------------------------------------------------------ steps

    private static function told(Business $business, RentTenancy $tenancy, string $kind, ?Voucher $voucher): bool
    {
        return RentMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', $kind)
            ->when($kind === RentMessage::RECEIPT, fn ($q) => $q->where('voucher_id', $voucher?->getKey()), fn ($q) => $q->where('party_id', $tenancy->party_id)->where('day', RentSettings::today()))->exists();
    }

    private static function rows(RentTenancy $tenancy): \Illuminate\Database\Query\Builder
    {
        return DB::table('rent_sms_yes')->where('business_id', $tenancy->business_id)->where('party_id', $tenancy->party_id);
    }

    private static function left(?int $after): string
    {
        return match (true) {
            $after === null, $after === 0 => '',
            $after > 0 => ' '.__('rent_bills.sms.owed', ['sum' => self::sum($after)]),
            default => ' '.__('rent_bills.sms.ahead', ['sum' => self::sum(-$after)]),
        };
    }

    /** No sign for taka in English: it would make the text three times as long. */
    private static function sum(int $paisa): string
    {
        return app()->getLocale() === 'en' ? str_replace('৳', 'Tk ', SheetList::sum($paisa)) : SheetList::sum($paisa);
    }

    /** @param callable(): string $do */
    private static function inLanguage(Business $business, callable $do): string
    {
        $was = app()->getLocale();
        app()->setLocale($business->setting('document_language') === 'en' ? 'en' : 'bn');

        try {
            return $do();
        } finally {
            app()->setLocale($was);
        }
    }
}
