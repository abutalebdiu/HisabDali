<?php

namespace App\Modules\Templates\Database\Seeders;

use App\Modules\Templates\Models\NotificationTemplate;
use App\Modules\Templates\Models\NotificationTemplateVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The first texts of the templates the app already needs (M22.01, M22.03).
 * The HisabDali admin changes them at /admin/templates (PG-D14). Running it
 * again changes nothing already there (matched by key and channel).
 *
 * Sources:
 * - otp.* and security.password_changed: final texts of SRS Part 6a §7.5;
 *   the OTP code on the site's sign-up and forgot-password pages (6 digits,
 *   5 minutes, lang/bn/site.php auth).
 * - staff.invite: the SMS the staff page shows today (staff.sms_text in
 *   app/Modules/Staff/lang), with {placeholders} in place of :business and
 *   :role; it goes from the business's SMS pack (the staff form turns the
 *   SMS off without balance).
 * - party.dues_reminder, party.statement: SRS Part 7 M10.05 (business
 *   name, due, date and contact only, BR-M10.05-03).
 * - shop.order_placed: the order number the buyer gets by SMS
 *   (lang/bn/account.php orders).
 * - billing.*, sms.balance_low: in-app and push notices of trial, payment
 *   and SMS balance (Part 7 M22.07, MSG-M22.07-01).
 */
class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::templates() as $row) {
            DB::transaction(function () use ($row) {
                $template = NotificationTemplate::query()->where('key', $row['key'])->where('channel', $row['channel'])->first();

                if ($template !== null) {
                    return;
                }

                $template = NotificationTemplate::create($row);

                $version = new NotificationTemplateVersion($template->only(['max_segments', 'title_bn', 'title_en', 'body_bn', 'body_en']) + [
                    'version' => 1,
                    'change_note' => 'প্রথম লেখা',
                ]);
                $version->template()->associate($template);
                $version->save();
            });
        }
    }

    /** @return list<array<string, mixed>> */
    public static function templates(): array
    {
        $otp = ['app', 'code', 'minutes', 'hash'];

        return [
            // OTP: paid by HisabDali, always 1 SMS.
            self::sms('otp.code', 'platform', 1, 'OTP কোড', 'OTP code', $otp,
                '{app} কোড: {code}। {minutes} মিনিট বৈধ। কাউকে বলবেন না। {hash}',
                '{app} code: {code}. Valid {minutes} min. Do not share it. {hash}'),
            self::sms('otp.code_change_mobile', 'platform', 1, 'নম্বর বদলের কোড', 'Code to change number', ['app', 'code', 'hash'],
                '{app}: নম্বর বদলের কোড {code}। কাউকে বলবেন না। {hash}',
                '{app}: code to change your number {code}. Do not share it. {hash}'),
            self::sms('otp.code_delete', 'platform', 1, 'অ্যাকাউন্ট মোছার কোড', 'Code to delete account', ['app', 'code', 'hash'],
                '{app}: অ্যাকাউন্ট মোছার কোড {code}। কাউকে বলবেন না। {hash}',
                '{app}: code to DELETE your account {code}. Do not share it. {hash}'),
            self::sms('otp.code_export', 'platform', 1, 'সব তথ্য নামানোর কোড', 'Code to download data', ['app', 'code', 'hash'],
                '{app}: সব তথ্য নামানোর কোড {code}। কাউকে বলবেন না। {hash}',
                '{app}: code to download all your data {code}. Do not share it. {hash}'),
            self::sms('security.password_changed', 'platform', 2, 'পাসওয়ার্ড বদলের খবর', 'Password changed', ['app'],
                '{app}: আপনার পাসওয়ার্ড বদলানো হয়েছে। আপনি না করে থাকলে এখনই অ্যাপে "পাসওয়ার্ড ভুলে গেছি" দিয়ে নতুন পাসওয়ার্ড দিন।',
                '{app}: your password was changed. If this was not you, use "Forgot password" in the app now to set a new one.'),

            // From the business's SMS pack.
            self::sms('staff.invite', 'business', 2, 'কর্মীকে আমন্ত্রণ', 'Staff invite', ['app', 'business', 'role', 'days'],
                '{app}: {business} আপনাকে "{role}" হিসেবে যোগ দিতে বলেছে। hisabdali.com-এ এই নম্বরে লগইন করে আমন্ত্রণটা নিন। {days} দিন পর্যন্ত।',
                '{app}: {business} invited you to join as "{role}". Sign in at hisabdali.com with this number to take the invite. Valid {days} days.'),
            self::sms('party.dues_reminder', 'business', 1, 'বাকির তাগাদা', 'Dues reminder', ['business', 'amount', 'phone'],
                '{business}: আপনার কাছে বাকি ৳{amount}। ফোন: {phone}',
                '{business}: you owe Tk {amount}. Phone: {phone}'),
            self::sms('party.statement', 'business', 2, 'লেনদেনের পরে হিসাব', 'Statement after a transaction', ['business', 'date', 'amount', 'balance', 'phone'],
                '{business}: {date} তারিখে আপনার হিসাবে ৳{amount} যোগ হয়েছে। এখন মোট বাকি ৳{balance}। যোগাযোগ: {phone}',
                '{business}: Tk {amount} was added to your account on {date}. Total due now Tk {balance}. Contact: {phone}'),
            self::sms('shop.order_placed', 'business', 2, 'অর্ডার পেয়েছি', 'Order received', ['business', 'order_no', 'phone'],
                '{business}: অর্ডার {order_no} পেয়েছি। পাঠানোর সময় SMS-এ জানাব। ফোন: {phone}',
                '{business}: we got your order {order_no}. We will SMS you when it is sent. Phone: {phone}'),

            // In the app and on the phone: no SMS cost.
            self::note('staff.invite', 'in_app', 'কর্মীকে আমন্ত্রণ', 'Staff invite', ['business', 'role', 'days'],
                'নতুন আমন্ত্রণ', 'New invite',
                '{business} আপনাকে "{role}" হিসেবে যোগ দিতে বলেছে। {days} দিনের মধ্যে "যোগ দিন" চাপুন।',
                '{business} invited you to join as "{role}". Tap "Join" within {days} days.'),
            self::note('billing.trial_ending', 'in_app', 'ট্রায়াল শেষ হচ্ছে', 'Trial ending', ['business', 'date'],
                'ট্রায়াল শেষ হচ্ছে', 'Trial ending',
                '{business}-এর ট্রায়াল {date}-এ শেষ হবে। চালু রাখতে মাসিক fee দিন। আপনার কোনো তথ্য মুছবে না।',
                'The trial of {business} ends on {date}. Pay the monthly fee to keep it running. None of your data is deleted.'),
            self::note('billing.trial_ending', 'push', 'ট্রায়াল শেষ হচ্ছে', 'Trial ending', ['app', 'days'],
                null, null,
                '{app}: আপনার ট্রায়াল {days} দিন পরে শেষ হবে',
                '{app}: your trial ends in {days} days'),
            self::note('billing.payment_received', 'in_app', 'টাকা পেয়েছি', 'Payment received', ['business', 'month', 'amount'],
                'টাকা পেয়েছি', 'Payment received',
                '{business}-এর {month} মাসের ৳{amount} পেয়েছি। ধন্যবাদ।',
                'We received Tk {amount} for {business}, {month}. Thank you.'),
            self::note('sms.balance_low', 'in_app', 'SMS কমে গেছে', 'SMS balance low', ['count'],
                'SMS কমে গেছে', 'SMS balance low',
                'SMS ব্যালান্স কমে {count}টি হয়েছে। বাকির তাগাদা চালু রাখতে SMS প্যাক কিনুন।',
                'SMS balance is down to {count}. Buy an SMS pack to keep dues reminders going.'),
        ];
    }

    private static function sms(string $key, string $paidBy, int $segments, string $nameBn, string $nameEn, array $placeholders, string $bn, string $en): array
    {
        return [
            'key' => $key, 'channel' => 'sms', 'paid_by' => $paidBy, 'max_segments' => $segments,
            'name_bn' => $nameBn, 'name_en' => $nameEn, 'placeholders' => $placeholders,
            'title_bn' => null, 'title_en' => null, 'body_bn' => $bn, 'body_en' => $en,
        ];
    }

    private static function note(string $key, string $channel, string $nameBn, string $nameEn, array $placeholders, ?string $titleBn, ?string $titleEn, string $bn, string $en): array
    {
        return [
            'key' => $key, 'channel' => $channel, 'paid_by' => 'platform', 'max_segments' => null,
            'name_bn' => $nameBn, 'name_en' => $nameEn, 'placeholders' => $placeholders,
            'title_bn' => $titleBn, 'title_en' => $titleEn, 'body_bn' => $bn, 'body_en' => $en,
        ];
    }
}
