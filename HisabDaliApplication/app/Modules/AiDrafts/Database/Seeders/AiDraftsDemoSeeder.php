<?php

namespace App\Modules\AiDrafts\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Ai\Support\PersonalData;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\DraftMasker;
use App\Modules\AiDrafts\Support\EntryDrafts;
use App\Modules\Cashbook\Database\Seeders\CashbookDemoSeeder;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M36.02 and M36.08 on the demo farm (CashbookDemoSeeder::farm(),
 * "রহিম খামার"), as its owner: four AI drafts made from Bangla sentences with the
 * offline fake provider's rules (no AI service, no ai_calls row, nothing posted):
 * a sale still open for confirming, an expense the owner discarded ("টাকা ভুল"),
 * a collection still open, and a "ফসল তোলা" sentence that failed as unsupported.
 * The discarded and failed drafts are dated last week and put in the review
 * queue as pending, so the admin's "পর্যালোচনা" page has something to show.
 *
 * Guarded: does nothing without the farm or the ai_drafts table; safe to run
 * again (stops when the farm already has AI drafts). Nothing is confirmed here,
 * because a confirmed draft needs a real voucher from the services.
 */
class AiDraftsDemoSeeder extends Seeder
{
    private const SENTENCES = [
        // sentence, discard reason (null = keep open), days ago, sample for review
        ['আজ রহিমের কাছে ৫ মণ ধান বিক্রি করলাম ৬০০০ টাকায়, ২০০০ বাকি', null, 0, false],
        ['গতকাল সেচ খরচ দিলাম ১২০০ টাকা', 'wrong_amount', 7, true],
        ['রহিম ৫০০ টাকা বাকি টাকা দিল', null, 0, false],
        ['আজ ২০ মণ ধান তুললাম', null, 8, true],
    ];

    public function run(): void
    {
        $business = CashbookDemoSeeder::farm();

        if ($business === null || ! Schema::hasTable('ai_drafts') || ! Schema::hasTable('ai_review_items')) {
            $this->command?->warn('AiDraftsDemoSeeder: no demo farm or no ai_drafts table; nothing seeded.');

            return;
        }

        if (AiDraft::everywhere()->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $owner = User::query()->find($business->owner_id);
        if ($owner === null) {
            return;
        }

        CashbookDemoSeeder::open($business);

        try {
            foreach (self::SENTENCES as [$text, $reason, $daysAgo, $review]) {
                $draft = EntryDrafts::fromAi($business, $owner, $text, $this->answer($business, $owner, $text), true, null, [
                    'prompt_version' => 'entry_draft v1 (demo)',
                    'latency_ms' => 1200 + 300 * $daysAgo,
                ]);

                if ($reason !== null && $draft->isOpen()) {
                    $draft = EntryDrafts::discard($draft, $reason, $owner);
                }

                if ($daysAgo > 0) {
                    $at = CarbonImmutable::now()->subDays($daysAgo);
                    $draft->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
                }

                if ($review) {
                    $this->review($draft, $business);
                }
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The fake provider's answer, as the gateway would hand it back: masked going in, names put back. */
    private function answer(Business $business, User $owner, string $text): array
    {
        $masked = PersonalData::mask($text, DraftMasker::names($business, $owner));

        return PersonalData::unmaskArray(FakeProvider::entryDraft($masked['text'], AiDraftSettings::list('draft_types')), $masked['map']);
    }

    private function review(AiDraft $draft, Business $business): void
    {
        $week = CarbonImmutable::now('Asia/Dhaka')->startOfWeek(CarbonImmutable::MONDAY)->subWeek()->toDateString();

        AiReviewItem::query()->firstOrCreate(['ai_draft_id' => $draft->getKey()], [
            'business_id' => $business->getKey(),
            'week_start' => $week,
            'stratum' => $draft->status === AiDraft::FAILED ? 'failed' : 'discarded',
            'status' => AiReviewItem::PENDING,
            'seed' => 'demo',
        ]);
    }
}
