<?php

namespace App\Modules\NumberChange\Database\Seeders;

use App\Models\User;
use App\Modules\NumberChange\Models\AccountSecurityRequest;
use Illuminate\Database\Seeder;

/**
 * M01.06 Sample account security requests (local only), for the admin
 * queue /admin/number-recovery. Running it again adds nothing.
 *
 *  - "করিম মিয়া" (01711000021, not used for 8 months): a recovery request
 *    from 01811000022 with the business name, village and a party name;
 *  - "সালমা বেগম" (01711000023, not used for 7 months): a release request
 *    from the new holder of that number;
 *  - "নূরুল ইসলাম" (01711000025): a number change without the old SIM,
 *    waiting its 72 hours (read only in the queue).
 */
class NumberChangeSeeder extends Seeder
{
    public function run(): void
    {
        $karim = $this->user('+8801711000021', 'করিম মিয়া', 'bogura', 'শিবগঞ্জ', 240);
        $salma = $this->user('+8801711000023', 'সালমা বেগম', 'jashore', 'ঝিকরগাছা', 210);
        $nurul = $this->user('+8801711000025', 'নূরুল ইসলাম', 'dinajpur', 'বিরল', 1);

        $this->request($karim, 'dormant_recovery', '+8801811000022', [
            'claim_note' => 'পুরনো সিম হারিয়ে গেছে, পাসওয়ার্ডও মনে নেই। খামারের হিসাব এই অ্যাকাউন্টে।',
            'answers_enc' => [
                'business_name' => 'করিম পোল্ট্রি খামার',
                'place' => 'মোকামতলা, শিবগঞ্জ',
                'party_or_plot' => 'আজিজ ফিড স্টোর',
                'staff_contact' => '+8801911000027',
            ],
        ], 2);

        $this->request($salma, 'number_release', '+8801711000023', [
            'claim_note' => 'নতুন সিম কিনেছি, লগইন করতে গেলে অন্যের নাম দেখায়।',
        ], 1);

        $this->request($nurul, 'mobile_change', '+8801611000026', [
            'effective_at' => now()->addHours(50),
        ], 0);
    }

    private function user(string $mobile, string $name, string $district, string $upazila, int $idleDays): User
    {
        $user = User::query()->firstOrCreate(['mobile' => $mobile], [
            'name' => $name,
            'password' => 'hisab1234',
            'district' => $district,
            'upazila' => $upazila,
        ]);

        if ($idleDays > 30 && $user->wasRecentlyCreated) {
            $user->forceFill(['last_login_at' => now()->subDays($idleDays), 'created_at' => now()->subDays($idleDays + 400)])->save();
        }

        return $user;
    }

    /** @param  array<string, mixed>  $extra */
    private function request(User $user, string $type, string $mobile, array $extra, int $daysAgo): void
    {
        if (AccountSecurityRequest::query()->where('user_id', $user->getKey())->where('request_type', $type)->exists()) {
            return;
        }

        $row = new AccountSecurityRequest(['claim_note' => $extra['claim_note'] ?? null]);
        $row->setMobile($mobile)->forceFill([
            'user_id' => $user->getKey(),
            'request_type' => $type,
            'status' => 'pending',
            'answers_enc' => $extra['answers_enc'] ?? null,
            'effective_at' => $extra['effective_at'] ?? null,
            'created_at' => now()->subDays($daysAgo),
        ])->save();
    }
}
