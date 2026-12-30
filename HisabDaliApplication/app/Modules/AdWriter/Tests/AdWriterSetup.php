<?php

namespace App\Modules\AdWriter\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AdWriter\Models\AdAiDraft;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Business\BusinessSetup;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** The AI for ads switched on, a person who agreed to it, a business that pays or HisabDali, and what the AI "answers". Added by hand (batch 48). */
trait AdWriterSetup
{
    use AiTestSetup;

    private function aiOn(array $features = ['ad_writer' => true, 'ad_reply' => true]): void
    {
        $this->aiSetUp();
        AiSettings::fake(['features' => $features + AiSettings::DEFAULTS['features']]);
        $this->consentAi($this->person);
    }

    /** HisabDali pays: so many a month for one person, so many a day for all. */
    private function hisabdaliPays(int $month = 5, int $day = 50, array $more = []): void
    {
        AdSettings::fake(['ai_free_on' => 1, 'ai_person_month' => $month, 'ai_all_day' => $day] + $more);
    }

    private function shopOf(User $user, string $name = 'রহিম স্টোর'): Business
    {
        $business = BusinessSetup::create($user, ['name' => $name, 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->enableAi($business);

        return $business;
    }

    /** @param array<string, mixed> $over */
    private function answer(array $over = []): void
    {
        FakeProvider::respond(['text' => json_encode($over + [
            'result' => 'ok', 'title' => 'Walton ফ্রিজ, রুপালি রং', 'description' => "রুপালি রঙের দুই দরজার ফ্রিজ।\nডান পাশে হালকা দাগ দেখা যাচ্ছে।", 'category' => 'fridges', 'condition' => 'good',
            'brand' => 'walton', 'model' => null, 'fields' => ['litres' => '২৫২ লিটার', 'warranty' => 'running'], 'unsure' => ['litres', 'brand'],
        ], JSON_UNESCAPED_UNICODE), 'input_tokens' => 100, 'output_tokens' => 50]);
    }

    /** A draft with a picture and nothing else. */
    private function bare(string $title = ''): Ad
    {
        $this->post(route('ads.photo_start'), ['photos' => [$this->picture(3)]])->assertSessionHasNoErrors()->assertRedirect();
        $ad = Ad::query()->where('user_id', auth()->id())->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
        $title === '' || $ad->forceFill(['title' => $title])->save();

        return $ad->refresh();
    }

    /** What the browser sends of an empty form with the button of the AI. @param array<string, mixed> $over */
    private function press(Ad $ad, array $over = []): TestResponse
    {
        return $this->post(route('ads.save', $ad), $over + ['do' => 'ai_write', 'title' => $ad->title, 'category' => (string) $ad->ad_category_id, 'description' => (string) $ad->description, 'contact' => 'chat', 'name' => 'রহিম মিয়া', 'ai_key' => (string) Str::uuid()]);
    }

    private function lastDraft(Ad $ad): AdAiDraft
    {
        return AdAiDraft::query()->where('ad_id', $ad->getKey())->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** What went to the AI as text. */
    private function sentWords(): string
    {
        return json_encode(array_map(fn (array $c) => [$c['messages'], array_diff_key($c['opts'], ['pictures' => 1])], FakeProvider::$calls), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** No name of a word is left on the page. */
    private function assertWords(TestResponse $page): void
    {
        $html = strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->assertOk()->getContent()));
        $this->assertDoesNotMatchRegularExpression('/\b(ad_writer|ad_chat|classifieds|ads_public|ai_[a-z]+)\.[a-z_]+/', $html);
    }
}
