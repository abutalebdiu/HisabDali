<?php

namespace App\Modules\EduMessages\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Vouchers\Support\VoucherWatcher;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M73.03 The receipt of fees by SMS: what was taken, for which class and roll,
 * and the number of the receipt; no name. While the institution has switched
 * it on, it goes by itself after the money was written down for good, only
 * for money of today or yesterday; one from the evening, or while the SMS were
 * used up, goes with the hourly job within a day. By hand from the page of
 * the receipt as long as it did not go. Added by hand (batch 43).
 */
final class ReceiptSms implements VoucherWatcher
{
    /** Told in the transaction of the voucher: the SMS waits until everything is written. */
    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        $house = Houses::ofVoucher((string) $voucher->voucher_type);

        if ($house === null) {
            return;
        }

        $id = (string) $voucher->getKey();
        DB::afterCommit(function () use ($id, $house) {
            try {
                $receipt = EduReceipt::query()->withoutGlobalScope('business')->where('voucher_id', $id)->first();
                $business = $receipt === null ? null : Business::query()->find($receipt->business_id);
                $business !== null && self::byItself($business, $house, $receipt);
            } catch (Throwable $e) {
                // The money is written; an SMS never spoils that.
                Log::warning('edu_messages.receipt failed', ['voucher' => $id, 'error' => $e::class]);
            }
        });
    }

    public static function find(Business $business, string $house, string $id): ?EduReceipt
    {
        return Str::isUuid($id) ? EduReceipt::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->find($id) : null;
    }

    /**
     * How it stands with the SMS of a receipt.
     *
     * @return array{block: ?string, sent: ?EduMessage, plan: ?array<string, mixed>} block: off, undone, not_agreed, no_mobile, told, hours; null = can go now
     */
    public static function state(Business $business, string $house, EduReceipt $receipt): array
    {
        $sent = EduMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('kind', EduMessage::RECEIPT)->where('ref_id', $receipt->getKey())->orderByDesc('created_at')->first();

        if ($sent !== null && $sent->state !== EduMessage::FAILED) {
            return ['block' => 'told', 'sent' => $sent, 'plan' => null];
        }

        if (! MessageSettings::of($business, $house)['receipt']) {
            return ['block' => 'off', 'sent' => $sent, 'plan' => null];
        }

        if (! $receipt->stands()) {
            return ['block' => 'undone', 'sent' => $sent, 'plan' => null];
        }

        $plan = self::plan($business, $house, $receipt);

        return ['block' => $plan['blocks'][(string) $receipt->party_id] ?? (GuardianSms::open() ? null : 'hours'), 'sent' => $sent, 'plan' => $plan];
    }

    /** By hand. @return array{sent: int, failed: int, empty: bool} @throws EduMessageException */
    public static function send(Business $business, string $house, EduReceipt $receipt, string $userId): array
    {
        $state = self::state($business, $house, $receipt);
        $state['block'] === null || throw new EduMessageException($state['block'] === 'hours' ? 'hours' : 'receipt_'.$state['block'], $state['block'] === 'hours' ? GuardianSms::hourWords() : []);

        return GuardianSms::send($business, $house, EduMessage::RECEIPT, (string) $receipt->getKey(), $state['plan'], $userId);
    }

    /** Does the hourly job still take it (the page says so at night)? */
    public static function waits(Business $business, string $house, EduReceipt $receipt): bool
    {
        $since = MessageSettings::of($business, $house)['since'];

        return $since !== null && $receipt->created_at >= max(now()->subHours(14), CarbonImmutable::parse($since)) && self::fresh($receipt);
    }

    /** The job: receipts of the last day that could not go at once. @return int how many were sent */
    public static function run(): int
    {
        $sent = 0;

        if (! GuardianSms::open()) {
            return 0;
        }

        foreach (Houses::keys() as $house) {
            Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'edu_messages'->'{$house}'->>'receipt', 'false') = 'true'")->orderBy('id')->each(function (Business $business) use (&$sent, $house) {
                $since = max(now()->subDay(), CarbonImmutable::parse(MessageSettings::of($business, $house)['since'] ?? 'now'));

                foreach (EduReceipt::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('created_at', '>=', $since)
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('edu_messages as m')->whereRaw('m.ref_id = edu_receipts.id::text')->where('m.kind', EduMessage::RECEIPT))->orderBy('created_at')->limit((int) MessageSettings::get('sms_max'))->get() as $receipt) {
                    try {
                        $done = self::byItself($business, $house, $receipt);
                        $sent += $done['sent'] ?? 0;

                        if ($done['empty'] ?? false) {
                            break;
                        }
                    } catch (Throwable $e) {
                        Log::warning('edu_messages.receipt failed', ['receipt' => (string) $receipt->getKey(), 'error' => $e::class]);
                    }
                }
            });
        }

        return $sent;
    }

    /** "… ক্লাস ৫, রোল ১২-এর ফি ১,০০০ টাকা পাওয়া গেছে …" @param Collection<int, EduStudent> $students */
    public static function text(Business $business, EduReceipt $receipt, Collection $students): string
    {
        return GuardianSms::words($business, fn () => (string) Houses::say((string) $receipt->house, 'edu_messages.text.receipt', ['business' => GuardianSms::from($business), 'who' => GuardianSms::who($students->map(fn (EduStudent $s) => $s->plain())->all()), 'sum' => GuardianSms::sum((int) $receipt->amount_paisa), 'date' => Display::date($receipt->day), 'number' => Display::digits($receipt->number())]));
    }

    // ------------------------------------------------------------------ steps

    /** @return array{sent: int, failed: int, empty: bool}|null null: nothing to do now */
    private static function byItself(Business $business, string $house, EduReceipt $receipt): ?array
    {
        if (! self::fresh($receipt)) {
            return null;
        }

        $state = self::state($business, $house, $receipt);

        return $state['block'] === null ? GuardianSms::send($business, $house, EduMessage::RECEIPT, (string) $receipt->getKey(), $state['plan'], null, true) : null;
    }

    /** Money of today or yesterday; older money that is written down later goes without an SMS. */
    private static function fresh(EduReceipt $receipt): bool
    {
        return $receipt->day->toDateString() >= CarbonImmutable::now('Asia/Dhaka')->subDay()->toDateString();
    }

    /** @return array<string, mixed> GuardianSms::plan() for this one guardian */
    private static function plan(Business $business, string $house, EduReceipt $receipt): array
    {
        $ids = DB::table('edu_receipt_lines as l')->join('edu_charges as c', 'c.id', '=', 'l.charge_id')->where('l.receipt_id', $receipt->getKey())->distinct()->pluck('c.student_id')->map(strval(...))->all();
        $students = Students::query($business, $house)->whereIn('edu_students.id', $ids)->with(['party', 'current.group'])->orderBy('edu_students.number')->get();
        // The sum is that of the whole receipt, so the yes must stand for every child on it, and by the one who paid.
        $agreed = $ids !== [] && ! in_array(false, Consents::sms($business, $house, $ids), true) && $students->every(fn (EduStudent $s) => (string) $s->party_id === (string) $receipt->party_id);

        return GuardianSms::plan($business, $house, EduMessage::RECEIPT, (string) $receipt->getKey(), collect([(object) ['party' => $receipt->party, 'students' => $ids, 'sms_ok' => $agreed, 'body' => self::text($business, $receipt, $students)]]));
    }
}
