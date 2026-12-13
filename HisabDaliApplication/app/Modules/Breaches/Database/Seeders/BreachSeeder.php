<?php

namespace App\Modules\Breaches\Database\Seeders;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Support\BreachNotices;
use App\Modules\Breaches\Support\Breaches;
use Illuminate\Database\Seeder;

/**
 * M26.08 Sample incidents (local only). Written by hand. Running it again
 * adds nothing. Run after the platform admins and PortalDemoSeeder.
 *
 *  - A yearly tabletop exercise (FR-M26.08-17): summary "অনুশীলন: …",
 *    closed as not_a_breach with root cause, actions and lessons.
 *  - An incident like the worked example BR-M26.08-07 (storage photos
 *    readable without sign-in): triaged high, the first business and its
 *    owner listed (legal holds placed), the lawyer review recorded, a
 *    notice drafted and saved but not yet approved, so a Super admin can
 *    try "অনুমোদন দিয়ে পাঠান" with their authenticator.
 */
class BreachSeeder extends Seeder
{
    public function run(): void
    {
        $admin = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get()
            ->first(fn (PlatformAdmin $a) => in_array('super', (array) $a->roles, true))?->user;

        if ($admin === null || BreachIncident::query()->exists()) {
            return;
        }

        // 1. The tabletop exercise, closed.
        $drill = Breaches::open([
            'summary' => 'অনুশীলন: অ্যাডমিন পাসওয়ার্ড ফাঁসের কাল্পনিক ঘটনা ধরে পুরো প্রক্রিয়া চালানো হলো',
            'detected_at' => now()->subDays(40)->toIso8601String(),
            'detection_source' => 'other',
        ], $admin);
        $drill = Breaches::update($drill, [
            'severity' => 'low', 'exposure' => 'possible', 'data_categories' => ['personal'], 'systems' => ['admin_panel'],
            'estimated_subjects' => 0, 'affected_scope' => 'কাল্পনিক; কোনো আসল তথ্য জড়িত নয়',
        ], 'অনুশীলনের মূল্যায়ন: কাল্পনিক ঘটনা', $drill->version, $admin);
        Breaches::close($drill, [
            'outcome' => 'not_a_breach',
            'reason' => 'এটি নির্ধারিত বার্ষিক অনুশীলন, আসল কোনো ঘটনা নয়',
            'root_cause' => 'অনুশীলনের জন্য বানানো কাল্পনিক কারণ: পাসওয়ার্ড ফাঁস',
            'actions_taken' => 'সতর্কতা থেকে ঘটনা খোলা, মূল্যায়ন, সাইন আউটের মহড়া, রিপোর্টের খসড়া',
            'lessons' => 'অন-কল অ্যাডমিনদের নম্বর হালনাগাদ রাখতে হবে; আইনজীবীর যোগাযোগ তালিকায় রাখা হলো',
        ], $drill->version, $admin);

        // 2. An open incident in the middle of the procedure.
        $business = Business::query()->orderBy('created_at')->first();
        $incident = Breaches::open([
            'summary' => 'ছবির লিংক লগইন ছাড়াই খুলছে বলে একজন ব্যবহারকারী জানিয়েছেন (স্টোরেজ নীতি বদলে গিয়েছিল)',
            'detected_at' => now()->subHours(5)->toIso8601String(),
            'started_at' => now()->subHours(11)->toIso8601String(),
            'detection_source' => 'user_report',
        ], $admin);
        $incident = Breaches::update($incident, [
            'severity' => 'high', 'exposure' => 'confirmed', 'data_categories' => ['personal', 'sensitive_personal'],
            'systems' => ['object_storage'], 'estimated_subjects' => 2,
            'affected_scope' => 'দুটি ব্যবসার জমির দলিলের ছবি; ব্যবসার মালিকেরা',
        ], 'মূল্যায়ন: অ্যাক্সেস লগে অচেনা ঠিকানা থেকে ৩ বার নামানো দেখা গেছে', $incident->version, $admin);

        if ($business !== null) {
            \Illuminate\Support\Facades\DB::table('breach_incident_subjects')->insert([
                ['incident_id' => $incident->getKey(), 'subject_type' => 'business', 'subject_id' => $business->getKey(), 'business_id' => null, 'data_categories' => json_encode(['personal', 'sensitive_personal']), 'notice_status' => 'pending', 'source' => 'query', 'legal_hold' => true, 'held_at' => now(), 'created_at' => now(), 'updated_at' => now()],
                ['incident_id' => $incident->getKey(), 'subject_type' => 'user', 'subject_id' => $business->owner_id, 'business_id' => null, 'data_categories' => json_encode(['personal', 'sensitive_personal']), 'notice_status' => 'pending', 'source' => 'query', 'legal_hold' => true, 'held_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ]);
            Breaches::event($incident, 'subjects_added', $admin, null, ['source' => 'query', 'query' => 'attachments_by_path', 'added' => 2]);
        }

        Breaches::note($incident, 'স্টোরেজ নীতি আগের অবস্থায় ফেরানো হয়েছে; সাইন করা লিংকের চাবি বদলানো হয়েছে', $admin);
        $incident = Breaches::decide($incident->fresh(), [
            'report_needed' => 'yes', 'notify_needed' => 'yes', 'decision_reason' => null,
            'lawyer_reviewed_at' => now()->subHour()->toIso8601String(), 'lawyer_reference' => 'মেমো ১৩-০১',
        ], $incident->fresh()->version, $admin);

        $draft = BreachNotices::draft($incident);
        $draft['what_happened_en'] = 'For some hours, 2 photos of your land deed could be opened without signing in.';
        $draft['what_we_did_bn'] = 'আমরা লিংক বন্ধ করেছি, চাবি বদলেছি এবং কারা দেখেছে তা খুঁজছি।';
        $draft['what_we_did_en'] = 'We closed the links, changed the keys and are checking who saw them.';
        BreachNotices::save($incident, $draft, ['in_app', 'push', 'sms'], $admin);
    }
}
