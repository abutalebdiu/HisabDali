<?php

namespace App\Modules\MyBills\Tests;

use App\Modules\Home\Tests\BreaksForms;
use App\Modules\MyDays\Support\Days;
use App\Modules\MyPapers\Models\MyPaper;
use App\Modules\MyTasks\Support\Tasks;
use App\Modules\RecurringBills\Models\RecurringBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M56 A form of the personal assistant sent with odd values is refused in words, never with an error page. Added by hand (batch 34). */
class MyOddValuesTest extends TestCase
{
    use BreaksForms;
    use MySetup;
    use RefreshDatabase;

    public function test_odd_values_never_break_a_page(): void
    {
        $this->setUpMine();
        $this->assertSame([], $this->breakForms($this->pages(), '/panel/my_'));
    }

    public function test_nothing_of_somebody_else_can_be_used(): void
    {
        $this->setUpMine();
        $theirs = $this->forms($this->pages(), '/panel/my_');
        $this->setUpMine();
        $own = $this->forms($this->pages(), '/panel/my_');
        // The own forms go through, so that a refusal says something.
        $this->assertGreaterThan(12, count(array_filter($own, fn (array $f) => $this->sent(...$f))));
        $this->assertSame([], $this->borrowed($theirs, $own));
    }

    public function test_a_sentence_of_digits_and_the_page_that_checks_it(): void
    {
        $this->setUpMine();

        foreach ([str_repeat('9', 40), str_repeat('৯', 30).' টাকা বাজার', '999999999999 কোটি কোটি টাকা', 'সাড়ে 99999999999999999 লাখ', '𝄞 <b>', '-0', '99:99 টায় ডাক্তার', '৩১ ফেব্রুয়ারি ৫০০ টাকা'] as $said) {
            $next = $this->post(route('panel.my_voice.store'), ['text' => $said])->assertRedirect()->headers->get('Location');
            $this->get((string) $next)->assertOk();
        }

        $this->post(route('panel.my_voice.store'), ['text' => 'কাল বিকেল পাঁচটায় ডাক্তার, আর বাজারে ৫০০ টাকা'])->assertRedirect(route('panel.my_voice.check'));
        $this->assertSame([], $this->breakForms(['/panel/my_voice/check'], '/panel/my_voice/confirm'));
    }

    public function test_every_page_has_its_words_in_english(): void
    {
        $this->setUpMine();
        $this->assertSame([], $this->wordless($this->pages(), 'my_[a-z_]+|documents|panel|ui|reports|home[a-z_]*|recurring_bills|validation'));
    }

    /** One of everything, and the address of every page about it. @return list<string> */
    private function pages(): array
    {
        $key = fn () => (string) Str::uuid();
        $this->post(route('panel.my_bills.store'), ['kind' => 'school', 'name' => 'রাফির স্কুল', 'amount_kind' => 'fixed', 'amount' => '1500', 'day' => '24'])->assertSessionHasNoErrors();
        $bill = RecurringBill::query()->sole();
        $run = $bill->runs()->first();
        $this->post(route('panel.my_papers.store'), ['kind' => 'passport', 'whose' => 'আমি', 'expires_on' => '2027-03-01', 'number' => 'AB1234567', 'pictures' => [UploadedFile::fake()->image('a.jpg', 300, 300)], 'form_key' => $key()])->assertSessionHasNoErrors();
        $paper = MyPaper::query()->sole();
        $day = Days::add($this->home, ['kind' => 'birthday', 'name' => 'মিনা', 'day' => 5, 'month' => 1, 'year' => 1990, 'words' => '', 'remind' => [1], 'form_key' => $key()], $this->homeUserId);
        $task = Tasks::add($this->home, ['title' => 'ছাদের ট্যাংক', 'day' => '2026-12-26', 'form_key' => $key()], $this->homeUserId);
        $pages = [];

        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && preg_match('#^panel/(my_|home_)#', $route->uri()) === 1) {
                foreach ($route->parameterNames() === [] ? ['x'] : array_filter([$bill->getKey(), $run?->getKey(), $paper->getKey(), $day->getKey(), $task->getKey()]) as $id) {
                    $pages[] = '/'.preg_replace('/\{\w+\??\}/', (string) $id, $route->uri());
                }
            }
        }

        $pages = [...$pages, '/panel/my_bills/create?kind=gas', '/panel/my_days/create?kind=birthday', '/panel/my_papers/create?kind=nid', '/panel/my_voice?text='.rawurlencode('কাল বিকেল পাঁচটায় ডাক্তার')];

        return $pages;
    }
}
