<?php

namespace App\Modules\Policies\Database\Seeders;

use App\Modules\Policies\Models\PolicyDocument;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The first versions of the policy pages (M24.04). The HisabDali admin
 * changes them at /admin/policies (PG-D15). Running it again leaves
 * what is there alone (matched by type and version), with one exception:
 * see renew().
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
    /** Texts corrected after they were seeded: md5 of the old Bangla and English text, whether everybody agrees anew, and what changed. */
    private const CHANGED = [
        'terms' => ['old' => '33cb48198eee9b39b0dc0781dd7c9b64', 'ask' => false,
            'bn' => 'মাসিক fee কখন লাগে, আর তথ্যের কপি নেওয়া ও অ্যাকাউন্ট মোছার কথা আরও ঠিক করে লেখা হয়েছে।',
            'en' => 'When the monthly fee is due, taking a copy of your data and deleting the account are written more exactly.'],
        'privacy' => ['old' => 'a6f8ce627e02f244d29262c5e30110d4', 'ask' => true,
            'bn' => 'কী কী তথ্য রাখা হয়, কে দেখতে পারে, আর কার কাছে যায়, কী এনক্রিপ্ট করা আর মোছার পরে কী থাকে, সব পুরো করে লেখা হয়েছে।',
            'en' => 'It now says in full what is kept, who can see it, who else gets it, what is encrypted and what stays after deletion.'],
        'sms_policy' => ['old' => '5dfecd7b7abfac48c8b73b8d5f2cc67d', 'ask' => false,
            'bn' => 'ফোনের app-এর কথা বাদ দেওয়া হয়েছে, কারণ app এখনো নেই।',
            'en' => 'The phone app is no longer mentioned, as there is none yet.'],
    ];

    public function run(): void
    {
        foreach (self::documents() as $row) {
            $exists = PolicyDocument::query()
                ->where('doc_type', $row['doc_type'])
                ->where('version', $row['version'])
                ->exists();

            if ($exists) {
                $this->renew($row);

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

    /**
     * The first texts said things that were not so (30 December 2026). Where
     * one of them is still live, just as it was seeded, the corrected text
     * goes live as the next version and the old one stays among the older
     * ones. A text that an admin published or a lawyer looked at, and a type
     * an admin has a draft of, are left to them.
     *
     * @param  array<string, mixed>  $row
     */
    private function renew(array $row): void
    {
        $change = self::CHANGED[$row['doc_type']] ?? null;
        $live = PolicyDocument::liveOf($row['doc_type']);

        if ($change === null || $live === null || $live->published_by !== null || $live->updated_by !== null || $live->lawyerSaw()
            || md5($live->body_bn.$live->body_en) !== $change['old'] || PolicyDocument::draftOf($row['doc_type']) !== null) {
            return;
        }

        DB::transaction(function () use ($row, $change, $live) {
            $live->forceFill(['status' => PolicyDocument::SUPERSEDED, 'superseded_at' => now()])->save();

            (new PolicyDocument)->forceFill([
                'version' => PolicyDocument::nextVersion($row['doc_type']),
                'change_summary_bn' => $change['bn'],
                'change_summary_en' => $change['en'],
                'requires_reconsent' => $change['ask'],
                'published_at' => now(),
            ] + $row)->save();
        });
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
                    "- লগইন, নম্বর যাচাই বা পাসওয়ার্ড ভোলার কোড (OTP): খরচ হিসাবডালির, আপনার প্যাক থেকে কাটে না।\n- বাকির তাগাদা, হিসাবের বিবরণ, কর্মীকে আমন্ত্রণ বা অর্ডারের খবর: আপনার ব্যবসার SMS প্যাক থেকে কাটে।\n- প্যাকে SMS না থাকলে এসব SMS যায় না; হিসাবডালির ভেতরের নোটিফিকেশন ঠিকই পৌঁছায়।",
                    '## ৩. কতগুলো SMS কাটে',
                    'বাংলা লেখায় একটা SMS-এ ৭০ অক্ষর ধরে; লম্বা হলে প্রতি ভাগে ৬৭ অক্ষর। ইংরেজিতে একটা SMS-এ ১৬০ অক্ষর; লম্বা হলে প্রতি ভাগে ১৫৩। যত ভাগ, তত SMS কাটে।',
                    '## ৪. কাকে পাঠানো যায়',
                    'শুধু আপনার নিজের গ্রাহক, পার্টি বা কর্মী, যাঁরা নম্বর দিয়েছেন। বিজ্ঞাপন, অচেনা নম্বরে গণ SMS বা ভয় দেখানো লেখা পাঠানো যাবে না। এমন হলে SMS পাঠানো বন্ধ করে দেওয়া হতে পারে।',
                ]),
                'body_en' => implode("\n\n", [
                    '## 1. How SMS is sent',
                    'To send SMS from HisabDali you buy an SMS pack from HisabDali. Messages go through our SMS provider, Bulk SMS BD. There is no way to send through another SMS service or your own number.',
                    '## 2. Who pays for which SMS',
                    "- Sign-in, number check and forgot-password codes (OTP): paid by HisabDali, never taken from your pack.\n- Due reminders, statements, staff invitations and order messages: taken from your business's SMS pack.\n- With no SMS left in the pack these are not sent; notifications inside HisabDali still arrive.",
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
