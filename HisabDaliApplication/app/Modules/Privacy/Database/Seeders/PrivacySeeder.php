<?php

namespace App\Modules\Privacy\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Privacy\Models\Consent;
use App\Modules\Privacy\Models\DataRequest;
use App\Modules\Privacy\Support\Age;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Database\Seeder;

/**
 * M26.04 Sample consents and data requests (local only). Running it again
 * adds nothing. Run after the Policies seeder (terms and privacy rows are
 * written only for a published version) and PortalDemoSeeder.
 *
 *  - The first business owner: terms and privacy agreed, AI entry on,
 *    offers and news switched off.
 *  - "তানভীর হাসান" (01711000011, password hisab1234), under 18: rows given
 *    with the guardian's permission (father "মোঃ হাসান আলী", 01711000009).
 *  - Data requests on /admin/data-requests: a copy asked by the owner
 *    (received), a deletion asked by "রুবিনা আক্তার" (in progress), an
 *    old copy request that is now 5 days late, and one done.
 */
class PrivacySeeder extends Seeder
{
    public function run(): void
    {
        $owner = Business::query()->orderBy('created_at')->first()?->owner;

        if ($owner && ! Consent::query()->where('user_id', $owner->getKey())->exists()) {
            Age::asked($owner) || Consents::sayAge($owner, false);
            $this->required($owner, null);
            Consents::setOptional($owner, 'ai_processing', true, 'app');
            Consents::setOptional($owner, 'marketing', true, 'app');
            Consents::setOptional($owner, 'marketing', false, 'web');
        }

        $minor = User::query()->firstOrCreate(['mobile' => '+8801711000011'], [
            'name' => 'তানভীর হাসান',
            'password' => 'hisab1234',
            'district' => 'bogura',
            'upazila' => 'শিবগঞ্জ',
        ]);

        if (! Consent::query()->where('user_id', $minor->getKey())->exists()) {
            Consents::sayAge($minor, true);
            $this->required($minor, ['name' => 'মোঃ হাসান আলী', 'mobile' => '+8801711000009', 'relation' => 'father']);
        }

        $rubina = User::query()->firstOrCreate(['mobile' => '+8801811000015'], [
            'name' => 'রুবিনা আক্তার',
            'password' => 'hisab1234',
            'district' => 'jashore',
            'upazila' => 'ঝিকরগাছা',
        ]);
        $karim = User::query()->firstOrCreate(['mobile' => '+8801911000017'], [
            'name' => 'আব্দুল করিম',
            'password' => 'hisab1234',
            'district' => 'dinajpur',
            'upazila' => 'বিরল',
        ]);

        if (DataRequest::query()->exists()) {
            return;
        }

        $rows = [
            // user, type, status, note, created (days ago), decision note
            [$owner, 'export', 'received', 'আমার দোকানের সব হিসাবের একটা কপি চাই, ব্যাংকে জমা দিতে হবে।', 5, null],
            [$rubina, 'delete', 'in_progress', 'আগের একটি খামারের তালিকায় আমার নাম ও নম্বর আছে, মুছে দিন।', 12, null],
            [$karim, 'export', 'received', 'গত বছরের বিক্রির হিসাবের কপি দরকার।', 35, null],
            [$rubina, 'export', 'done', null, 60, 'কপি ইমেইলে পাঠানো হয়েছে।'],
        ];

        foreach ($rows as [$user, $type, $status, $note, $days, $decision]) {
            if ($user === null) {
                continue;
            }

            $row = new DataRequest(['request_type' => $type, 'note' => $note]);
            $row->forceFill([
                'user_id' => $user->getKey(),
                'status' => $status,
                'channel' => 'web',
                'due_at' => now()->subDays($days)->addDays((int) config('hisabdali.privacy.request_due_days.'.$type, 30)),
                'started_at' => $status === 'in_progress' ? now()->subDays($days - 2) : null,
                'done_at' => $status === 'done' ? now()->subDays($days - 10) : null,
                'decision_note' => $decision,
                'created_at' => now()->subDays($days),
            ])->save();
        }
    }

    /** @param  array{name: string, mobile: string, relation: string}|null  $guardian */
    private function required(User $user, ?array $guardian): void
    {
        $types = array_values(array_filter(Consent::REQUIRED, fn ($t) => Consents::current($t)[1] !== null));

        if ($types !== []) {
            Consents::agree($user, $types, 'app', null, null, $guardian);
        }
    }
}
