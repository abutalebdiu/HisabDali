<?php

namespace App\Modules\HomeTax\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\HomeTax\Models\HomeTaxSheet;
use App\Modules\HomeTax\Support\TaxForm;
use App\Modules\HomeTax\Support\TaxSheets;

/** Local demo for M52.06: a list for the tax return in "নমুনা নিজের হিসাব", called by HomeDemoSeeder. Every sum is invented. Runs once. Added by hand (batch 32). */
final class HomeTaxDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (HomeTaxSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }
        $user = User::query()->findOrFail($userId);
        $year = TaxForm::yearNow();

        TaxSheets::save($business, $year - 1, 'income', ['heads' => [], 'lines' => ['1' => ['paisa' => 480000_00, 'words' => 'নমুনা: অফিসের বেতনের সনদ দেখে']]], $user);
        TaxSheets::save($business, $year - 1, 'wealth', ['places' => [], 'things' => [], 'last_wealth' => null, 'words' => 'নমুনা: জমির দলিলের কপি রাখতে হবে',
            'new' => [['line' => 'e', 'name' => 'নমুনা: গ্রামের জমি', 'paisa' => 350000_00], ['line' => 'i', 'name' => 'নমুনা: আসবাব ও ফ্রিজ', 'paisa' => 80000_00]]], $user);
        // The running year is not saved: its page shows what the last one hands on, with "still right?".
    }
}
