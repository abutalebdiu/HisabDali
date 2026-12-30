<?php

namespace App\Modules\Notifications\Database\Seeders;

use App\Modules\Templates\Models\NotificationTemplate;
use App\Modules\Templates\Models\NotificationTemplateVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * M22.03 FR-M22.03-10: the first in-app and push texts of the MS2
 * notifications (BR-M22.03-04 samples; final texts in Part 6 §7), added to
 * the Templates module's table so admins edit them on PG-D14 like the
 * others. Same pattern as NotificationTemplateSeeder (version 1, "প্রথম
 * লেখা"); a key and channel already there is left as it is, so running it
 * again changes nothing. Push texts use only lock-safe values ({app}, {n}),
 * never names or amounts (BR-M22.02-06). Added by hand.
 *
 * NTF-16 and NTF-17 (upload) are raised by the phone (FR-NTF-20) and have
 * no server row; their texts belong to the app, so they are not seeded.
 */
class NotificationTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::templates() as $row) {
            DB::transaction(function () use ($row) {
                if (NotificationTemplate::query()->where('key', $row['key'])->where('channel', $row['channel'])->exists()) {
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
        return [
            // NTF-14 task reminder: in-app per occurrence, push per business and day (count only).
            self::row('reminder.task_due', 'in_app', 'আজকের কাজ', "Today's task", ['plot', 'task', 'cycle'],
                'আজকের কাজ', "Today's task", '{plot}: {task}, {cycle}', '{plot}: {task}, {cycle}'),
            self::row('reminder.task_push', 'push', 'আজকের কাজ (ফোনে)', "Today's tasks (phone)", ['app', 'n'],
                null, null, '{app}: আজ {n}টি কাজ দেখার আছে', '{app}: {n} tasks to check today'),
            // NTF-15 stock short after a sync.
            self::row('stock.shortage', 'in_app', 'মজুদ কম পড়েছে', 'Stock short', ['item', 'qty'],
                'মজুদ কম পড়েছে', 'Stock short', '"{item}" হিসাবের চেয়ে {qty} কম। গুনে মিলিয়ে নিন।', '"{item}" is {qty} short of the records. Please count it.'),
            // Stock news on the lock screen (NTF-15, -21, -22): no item names.
            self::row('stock.news_push', 'push', 'মজুদের খবর (ফোনে)', 'Stock news (phone)', ['app'],
                null, null, '{app}: মজুদ নিয়ে নতুন খবর আছে', '{app}: news about your stock'),
            // NTF-18 payment due.
            self::row('reminder.payment_due', 'in_app', 'টাকা দেওয়ার দিন', 'Payment due', ['party', 'amount', 'title'],
                'টাকা দেওয়ার দিন', 'Payment due', '{party}-কে ৳{amount} ({title})', 'Tk {amount} to {party} ({title})'),
            self::row('reminder.payment_push', 'push', 'টাকা দেওয়ার দিন (ফোনে)', 'Payment due (phone)', ['app'],
                null, null, '{app}: টাকা দেওয়ার দিন এসেছে', '{app}: a payment is due'),
            // M22.05 (batch 18): an important message to a place on the lock screen.
            self::row('area.important', 'push', 'এলাকার জরুরি বার্তা (ফোনে)', 'Important message for an area (phone)', ['app'],
                null, null, '{app}: আপনার এলাকার জরুরি বার্তা আছে', '{app}: an important message for your area'),
            // M26.08 MSG-M26.08-09 (batch 49): nothing on the lock screen but "open the app".
            self::row('security.breach_notice', 'push', 'তথ্য নিয়ে নিরাপত্তা নোটিশ (ফোনে)', 'Security notice about data (phone)', ['app'],
                null, null, '{app}: আপনার তথ্য নিয়ে একটি নিরাপত্তা নোটিশ আছে। অ্যাপ খুলে দেখুন।', '{app}: there is a security notice about your data. Open the app to read it.'),
            // M22.07 MSG-M22.07-02 (sms.balance_low is in NotificationTemplateSeeder).
            self::row('sms.balance_empty', 'in_app', 'SMS শেষ', 'SMS used up', [],
                'SMS শেষ', 'SMS used up', 'SMS balance শেষ। এখন শুধু app-এ মনে করানো হবে। চালু রাখতে SMS প্যাক কিনুন।', 'SMS balance is used up. Reminders now show only in the app. Buy an SMS pack to keep them going.'),
        ];
    }

    private static function row(string $key, string $channel, string $nameBn, string $nameEn, array $placeholders, ?string $titleBn, ?string $titleEn, string $bn, string $en): array
    {
        return [
            'key' => $key, 'channel' => $channel, 'paid_by' => 'platform', 'max_segments' => null,
            'name_bn' => $nameBn, 'name_en' => $nameEn, 'placeholders' => $placeholders,
            'title_bn' => $titleBn, 'title_en' => $titleEn, 'body_bn' => $bn, 'body_en' => $en,
        ];
    }
}
