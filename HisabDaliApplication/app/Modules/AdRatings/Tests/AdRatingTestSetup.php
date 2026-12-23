<?php

namespace App\Modules\AdRatings\Tests;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Tests\AdChatTestSetup;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Testing\TestResponse;

/** A live ad of রহিম, talks about it in which the poster answered, and short ways to an opinion. Added by hand (batch 24). */
trait AdRatingTestSetup
{
    use AdChatTestSetup;

    /** The asker writes and the poster answers. */
    private function dealt(?Ad $ad = null, ?User $by = null): AdChat
    {
        $ad ??= $this->liveAd();
        $by ??= $this->asker;
        $this->as($by);
        $this->writeTo($ad)->assertSessionHasNoErrors();
        $chat = AdChat::query()->where('ad_id', $ad->getKey())->where('buyer_id', $by->getKey())->sole();
        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'জি, আছে।'])->assertSessionHasNoErrors();
        $this->as($by);

        return $chat->refresh();
    }

    /** @param array<string, mixed> $over */
    private function rate(AdChat $chat, array $over = []): TestResponse
    {
        return $this->post(route('account.ad_ratings.save', $chat), $over + ['stars' => '৪', 'body' => 'কথা রেখেছেন, জিনিসও ভালো।', 'words' => ['came' => 'yes', 'as_written' => 'no', 'price' => '']]);
    }

    /** One more person who dealt with the poster about this ad and gives so many stars. */
    private function another(Ad $ad, int $stars): AdRating
    {
        $chat = $this->dealt($ad, $this->newPerson(['name' => 'ক্রেতা '.fake()->lastName()]));
        $this->rate($chat, ['stars' => $stars])->assertSessionHasNoErrors();

        return AdRating::query()->where('ad_chat_id', $chat->getKey())->sole();
    }
}
