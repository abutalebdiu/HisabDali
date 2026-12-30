<?php

namespace App\Modules\Imports\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Support\Importer;
use Illuminate\Database\Seeder;

/**
 * Local demo for M26.10 (import from Excel or CSV): "রহিম ট্রেডার্স"
 * (PortalDemoSeeder) gets one CSV of old customer and supplier dues that
 * was uploaded and checked but not yet imported, so the owner can open
 * the preview and press "সব আনুন" (or upload another file).
 *
 * Nothing is posted here: the file stays at the preview step. Run after
 * PortalDemoSeeder and LedgerDemoSeeder (the party accounts 1100/2010 must
 * exist). Safe to run again: a business that already has an import is left
 * alone.
 */
class ImportDemoSeeder extends Seeder
{
    /** @var list<list<string>> */
    private const ROWS = [
        ['নাম', 'মোবাইল', 'কী হিসেবে', 'বাকি টাকা', 'পাবো না দেবো', 'গ্রাম বা এলাকা'],
        ['আবুল কাশেম', '০১৭১৫৫০০১০১', 'ক্রেতা', '৩,৪৫০', 'পাবো', 'বাড়ৈপাড়া'],
        ['ফাতেমা বেগম', '01915500102', 'ক্রেতা', '1200', 'পাবো', 'নয়াপাড়া'],
        ['মজিবর রহমান', '', 'ক্রেতা', '৮৫০', 'পাবো', 'হেমায়েতপুর'],
        ['সাভার পাইকারি ভান্ডার', '01815500104', 'বিক্রেতা', '১৮,৭০০', 'দেবো', 'সাভার বাজার'],
        ['নূর এন্টারপ্রাইজ', '01615500105', 'বিক্রেতা', '6500', 'দেবো', ''],
        ['হারুন অর রশিদ', '01715500106', 'ক্রেতা', '0', '', 'বাড়ৈপাড়া'],
    ];

    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();

        if (! $shop || $shop->status !== 'active') {
            $this->command?->warn('ImportDemoSeeder: রহিম ট্রেডার্স is missing or not active; no demo import.');

            return;
        }

        if (Import::withoutGlobalScope('business')->where('business_id', $shop->id)->exists()) {
            return;
        }

        $owner = User::query()->where('mobile', '+8801711000001')->value('id');
        $path = tempnam(sys_get_temp_dir(), 'hdimp');
        $out = fopen($path, 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        foreach (self::ROWS as $row) {
            \App\Support\Csv::put($out, $row, ',', '"', '');
        }
        fclose($out);

        try {
            $import = Importer::upload($shop, 'parties_opening_dues', $path, 'পুরোনো-বাকি-খাতা.csv', [
                'opening_date' => now('Asia/Dhaka')->subDays(10)->toDateString(),
            ], $owner, 'csv');

            Importer::preview($import);
        } catch (\Throwable $e) {
            $this->command?->warn('ImportDemoSeeder: '.(Importer::message($e) ?? $e->getMessage()));
        } finally {
            @unlink($path);
        }
    }
}
