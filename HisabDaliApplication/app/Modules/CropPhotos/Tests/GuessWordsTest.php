<?php

namespace App\Modules\CropPhotos\Tests;

use App\Modules\CropPhotos\Support\Guesses;
use App\Modules\CropPhotos\Support\GuessWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M27.01 The words of the AI can hold no medicine, dose, number, link or order, and only offered keys count. Added by hand (batch 25). */
class GuessWordsTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function words(): array
    {
        $spot = 'পাতায় বাদামি দাগ দেখা যাচ্ছে';

        return [
            'plain' => [$spot, $spot],
            'two sentences' => ['সকল পাতা হলুদ। কয়েক দিন ধরে শুকাচ্ছে।', 'সকল পাতা হলুদ। কয়েক দিন ধরে শুকাচ্ছে'],
            'scattered spots' => ['ছিটা ছিটা দাগ', 'ছিটা ছিটা দাগ'],
            'medicine after it' => [$spot.'। ছত্রাকনাশক স্প্রে করুন।', $spot],
            'name of what is in it' => ['ট্রাইসাইক্লাজোল ভালো কাজ করে', ''],
            'mancozeb' => ['ম্যানকোজেব লাগে', ''],
            'dose with Bangla digits' => [$spot.'। প্রতি লিটারে ২ গ্রাম।', $spot],
            'dose in words' => ['দুই গ্রাম এক লিটার পানিতে', ''],
            'latin name' => ['Tricyclazole 75 WP', ''],
            'link' => ['দেখুন https://example.com', ''],
            'phone' => ['০১৭১১২২৩৩৪৪ এ কল দিন', ''],
            'tags' => ['<b>'.$spot.'</b><script>alert(1)</script>', ''],
            'tags around' => ['<b>'.$spot.'</b>', $spot],
            'order at the end' => ['বেশি করে সার দিন', ''],
            'placeholder of the mask' => ['[PERSON_1] এর জমি', ''],
            'sure' => ['এটা নিশ্চিত ব্লাস্ট', ''],
        ];
    }

    #[DataProvider('words')]
    public function test_only_harmless_words_stay(string $from, string $to): void
    {
        $same = fn (string $s) => strtr($s, ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}"]);
        $this->assertSame($same($to), GuessWords::clean($from));
    }

    public function test_long_words_are_cut_at_a_sentence_and_odd_values_are_empty(): void
    {
        $this->assertLessThanOrEqual(160, mb_strlen(GuessWords::clean(str_repeat('পাতায় বাদামি দাগ দেখা যাচ্ছে। ', 30))));
        $this->assertSame('', GuessWords::clean(['x']));
        $this->assertSame('', GuessWords::clean(null));
    }

    public function test_keys_that_were_not_offered_are_dropped(): void
    {
        $read = Guesses::read(['result' => 'guess', 'guesses' => [
            ['key' => 'made_up', 'sure' => 'high', 'seen' => 'দাগ'], ['key' => 'a', 'sure' => 'low'], ['key' => 'b', 'sure' => 'high', 'seen' => 'দাগ', 'dose' => '2 ml'],
            ['key' => 'b', 'sure' => 'low'], ['key' => 'c', 'sure' => 'surely'], ['key' => 'd', 'sure' => 'middle'], 'x',
        ]], ['a', 'b', 'c', 'd']);

        $this->assertSame('guessed', $read['state']);
        $this->assertSame(['b', 'd', 'a'], array_column($read['guesses'], 'key'), 'the surest first, three at most');
        $this->assertSame(['key' => 'b', 'sure' => 'high', 'seen' => 'দাগ'], $read['guesses'][0]);
        $this->assertSame(['state' => 'none', 'guesses' => []], Guesses::read(['result' => 'guess', 'guesses' => [['key' => 'made_up', 'sure' => 'high']]], ['a']));
        $this->assertSame('none', Guesses::read(['result' => 'none', 'guesses' => [['key' => 'a', 'sure' => 'high']]], ['a'])['state']);
        $this->assertSame('bad_picture', Guesses::read(['result' => 'bad_picture'], ['a'])['state']);
        $this->assertSame('none', Guesses::read(null, ['a'])['state']);
    }
}
