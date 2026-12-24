<?php

namespace App\Modules\Meetings\Database\Seeders;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Support\Decisions;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Meetings\Support\MeetingSettings;
use Carbon\CarbonImmutable;

/** Local demo of M49.06: one meeting that took place, with who came and two decisions, and one to come. Everything is invented and marked নমুনা; a second run adds nothing. Added by hand (batch 31). */
final class MeetingDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (Meeting::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::parse(MeetingSettings::today());
        $people = PeopleList::query($business, People::MEMBER)->limit(5)->get();
        $id = fn (int $at): ?string => $people->get($at) === null ? null : (string) $people->get($at)->getKey();
        $held = Meetings::save($business, null, ['kind' => 'general', 'day' => $today->subWeeks(2)->toDateString(), 'hour' => '16:30', 'place' => 'নমুনা: সমিতির অফিস', 'agenda' => ['নমুনা: জমার নিয়ম', 'নমুনা: অফিসের ভাড়া']], $by);
        $held = Meetings::hold($held, ['came' => array_values(array_filter([$id(0), $id(1), $id(2), $id(4)])), 'guests' => 1, 'guests_words' => 'নমুনা: স্কুলের প্রধান শিক্ষক', 'chair_id' => $id(0), 'writer_id' => $id(1)]);
        [$rule, $rent] = $held->points()->get()->all();
        $held = Meetings::minutes($held, [(string) $rule->getKey() => 'নমুনা: সবাই মাসের ১০ তারিখের মধ্যে জমা দেওয়ার কথা বলেছেন।', (string) $rent->getKey() => 'নমুনা: এখনকার অফিস আরও এক বছর রাখা নিয়ে কথা হয়েছে।'], []);
        Decisions::save($held, null, ['words' => 'নমুনা: সঞ্চয় প্রতি মাসের ১০ তারিখের মধ্যে জমা হবে।', 'vote' => 'all', 'nothing' => true], $by);
        Decisions::save($held, null, ['words' => 'নমুনা: অফিসের ভাড়ার চুক্তি আরও এক বছরের জন্য করা হবে।', 'vote' => 'count', 'votes_for' => 3, 'votes_against' => 1, 'votes_none' => 0, 'party_id' => $id(1), 'until_on' => $today->addWeeks(2)->toDateString()], $by);
        Meetings::save($business, null, ['kind' => 'annual', 'day' => $today->addWeeks(3)->toDateString(), 'hour' => '10:00', 'place' => 'নমুনা: স্কুল মাঠ', 'agenda' => ['নমুনা: বছরের হিসাব', 'নমুনা: নতুন কমিটি', 'নমুনা: বিবিধ'], 'notes' => 'নমুনা তথ্য'], $by);
    }
}
