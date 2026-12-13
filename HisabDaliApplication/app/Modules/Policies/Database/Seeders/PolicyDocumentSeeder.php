<?php

namespace App\Modules\Policies\Database\Seeders;

use App\Modules\Policies\Models\PolicyDocument;
use Illuminate\Database\Seeder;

/**
 * The first versions of the policy pages (M24.04). The HisabDali admin
 * changes them at /admin/policies (PG-D15). Running it again changes
 * nothing already there (matched by type and version).
 *
 * - terms and privacy 1.0, published: the text the website shows today
 *   (site.terms / site.privacy in lang/bn|en/site.php), one "##" heading
 *   per section, so PolicyPages::sections() gives the site the same list.
 * - sms_policy 1.0, published: the owner's SMS rule (SMS only from an SMS
 *   pack bought from HisabDali, sent through Bulk SMS BD; OTP SMS paid by
 *   HisabDali) and how SMS parts are counted.
 * - refund 1.0, draft only: no refund rule has been decided yet, so it is
 *   a starting text for the owner to check before it is published.
 */
class PolicyDocumentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::documents() as $row) {
            $exists = PolicyDocument::query()
                ->where('doc_type', $row['doc_type'])
                ->where('version', $row['version'])
                ->exists();

            if ($exists) {
                continue;
            }

            // Only one draft per type: skip a seeded draft when the admin already started one.
            if ($row['status'] === PolicyDocument::DRAFT && PolicyDocument::draftOf($row['doc_type']) !== null) {
                continue;
            }

            (new PolicyDocument)->forceFill($row + [
                'published_at' => $row['status'] === PolicyDocument::PUBLISHED ? now() : null,
            ])->save();
        }
    }

    /** @return list<array<string, mixed>> */
    public static function documents(): array
    {
        return [
            [
                'doc_type' => 'terms',
                'version' => '1.0',
                'title_bn' => trans('site.terms.title', [], 'bn'),
                'title_en' => trans('site.terms.title', [], 'en'),
                'body_bn' => self::fromSite('terms', 'bn'),
                'body_en' => self::fromSite('terms', 'en'),
                'status' => PolicyDocument::PUBLISHED,
            ],
            [
                'doc_type' => 'privacy',
                'version' => '1.0',
                'title_bn' => trans('site.privacy.title', [], 'bn'),
                'title_en' => trans('site.privacy.title', [], 'en'),
                'body_bn' => self::fromSite('privacy', 'bn'),
                'body_en' => self::fromSite('privacy', 'en'),
                'status' => PolicyDocument::PUBLISHED,
            ],
            [
                'doc_type' => 'sms_policy',
                'version' => '1.0',
                'title_bn' => 'SMS নীতি',
                'title_en' => 'SMS policy',
                'body_bn' => implode("\n\n", [
                    '## ১. SMS কীভাবে যায়',
                    'হিসাবডালি থেকে SMS পাঠাতে হিসাবডালির কাছ থেকে SMS প্যাক কিনতে হয়। SMS যায় আমাদের SMS সেবাদাতা Bulk SMS BD-এর মাধ্যমে। অন্য কোনো SMS সেবা বা নিজের নম্বর থেকে পাঠানোর ব্যবস্থা নেই।',
                    '## ২. কোন SMS-এর খরচ কার',
                    "- লগইন, নম্বর যাচাই বা পাসওয়ার্ড ভোলার কোড (OTP): খরচ হিসাবডালির, আপনার প্যাক থেকে কাটে না।\n- বাকির তাগাদা, হিসাবের বিবরণ, কর্মীকে আমন্ত্রণ বা অর্ডারের খবর: আপনার ব্যবসার SMS প্যাক থেকে কাটে।\n- প্যাকে SMS না থাকলে এসব SMS যায় না; app-এর ভিতরের খবর ঠিকই পৌঁছায়।",
                    '## ৩. কতগুলো SMS কাটে',
                    'বাংলা লেখায় একটা SMS-এ ৭০ অক্ষর ধরে; লম্বা হলে প্রতি ভাগে ৬৭ অক্ষর। ইংরেজিতে একটা SMS-এ ১৬০ অক্ষর; লম্বা হলে প্রতি ভাগে ১৫৩। যত ভাগ, তত SMS কাটে।',
                    '## ৪. কাকে পাঠানো যায়',
                    'শুধু আপনার নিজের গ্রাহক, পার্টি বা কর্মী, যাঁরা নম্বর দিয়েছেন। বিজ্ঞাপন, অচেনা নম্বরে গণ SMS বা ভয় দেখানো লেখা পাঠানো যাবে না। এমন হলে SMS পাঠানো বন্ধ করে দেওয়া হতে পারে।',
                ]),
                'body_en' => implode("\n\n", [
                    '## 1. How SMS is sent',
                    'To send SMS from HisabDali you buy an SMS pack from HisabDali. Messages go through our SMS provider, Bulk SMS BD. There is no way to send through another SMS service or your own number.',
                    '## 2. Who pays for which SMS',
                    "- Sign-in, number check and forgot-password codes (OTP): paid by HisabDali, never taken from your pack.\n- Due reminders, statements, staff invitations and order messages: taken from your business's SMS pack.\n- With no SMS left in the pack these are not sent; in-app notices still arrive.",
                    '## 3. How many SMS are counted',
                    'Bangla text fits 70 characters in one SMS, or 67 per part when longer. English text fits 160 in one SMS, or 153 per part when longer. Each part counts as one SMS.',
                    '## 4. Who you may send to',
                    'Only your own customers, parties or staff who gave you their number. No advertising, bulk messages to unknown numbers or threatening text. Sending may be stopped if this happens.',
                ]),
                'status' => PolicyDocument::PUBLISHED,
            ],
            [
                'doc_type' => 'refund',
                'version' => '1.0',
                'title_bn' => 'টাকা ফেরতের নিয়ম',
                'title_en' => 'Refund policy',
                'body_bn' => implode("\n\n", [
                    '## ১. মাসিক fee',
                    'যে মাসের fee দেওয়া হয়েছে, সেই মাস শেষ হওয়া পর্যন্ত সেবা চালু থাকে। মাসের মাঝে বন্ধ করলে বাকি দিনের টাকা ফেরত দেওয়া হয় কিনা, তা এখানে লিখতে হবে।',
                    '## ২. SMS প্যাক',
                    'কেনা SMS প্যাকের না-পাঠানো SMS ফেরত বা অন্য ব্যবসায় সরানো যায় কিনা, তা এখানে লিখতে হবে।',
                    '## ৩. ভুল করে দুবার টাকা দিলে',
                    'একই টাকা দুবার কাটলে আমাদের জানান; যাচাই করে বাড়তি টাকা যেভাবে ফেরত দেওয়া হয়, তা এখানে লিখতে হবে।',
                ]),
                'body_en' => implode("\n\n", [
                    '## 1. Monthly fee',
                    'A paid month stays active until it ends. Whether the remaining days are refunded when you stop mid-month is to be written here.',
                    '## 2. SMS packs',
                    'Whether unsent SMS in a bought pack can be refunded or moved to another business is to be written here.',
                    '## 3. Paid twice by mistake',
                    'If the same amount is taken twice, tell us; how the extra amount is returned after checking is to be written here.',
                ]),
                'status' => PolicyDocument::DRAFT,
            ],
        ];
    }

    /** The website's sections of a page as Markdown: "## title" then the text. */
    public static function fromSite(string $page, string $locale): string
    {
        $sections = trans('site.'.$page.'.sections', [], $locale);

        if (! is_array($sections)) {
            return '';
        }

        return implode("\n\n", array_map(
            fn (array $section) => '## '.$section['title']."\n\n".$section['text'],
            $sections,
        ));
    }
}
