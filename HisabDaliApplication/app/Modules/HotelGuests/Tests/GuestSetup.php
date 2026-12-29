<?php

namespace App\Modules\HotelGuests\Tests;

use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\HotelGuests\Support\GuestException;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Tests\HotelSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** M69.03 Guests on top of HotelSetup. The gate is shut until openGate(). Names and numbers are invented. Added by hand (batch 41). */
trait GuestSetup
{
    use HotelSetup;

    /** An NID that no person has. */
    protected const NID = '1234509876';

    protected function setUpGuests(): void
    {
        Storage::fake('local');
        $this->setUpHotel();
    }

    /** As the opinion of a lawyer opens it. @param array<string, mixed> $more */
    protected function openGate(array $more = []): HotelPaperGate
    {
        $row = (new HotelPaperGate)->forceFill($more + ['lawyer' => 'নমুনা আইনজীবী', 'opinion_on' => '2026-12-20', 'words' => 'নমুনা মত: নম্বর রাখা যায়।', 'keep_days' => 30, 'pictures' => true]);
        $row->save();

        return $row;
    }

    /** One guest as the form sends it. @param array<string, mixed> $more @return array<string, mixed> */
    protected function row(array $more = []): array
    {
        return $more + ['name' => 'করিম সাহেব', 'age_group' => 'adult', 'nationality' => 'bd', 'from' => 'রাজশাহী', 'to' => 'টেকনাফ', 'why' => 'travel', 'seen_kind' => 'nid', 'seen_same' => '1'];
    }

    /** Checked in: করিম সাহেব, who booked, and his wife. @param array<string, mixed> $more of the stay */
    protected function came(array $more = []): HotelStay
    {
        return Guests::checkIn($this->stay($more), ['adults' => 2, 'children' => 0, 'guests' => [$this->row(), $this->row(['name' => 'সালমা বেগম', 'relation' => 'স্ত্রী', 'seen_same' => null])]], $this->by);
    }

    protected function guest(string $name): HotelGuest
    {
        return Guests::query((string) $this->hotel->id)->with(['party', 'stay'])->get()->firstOrFail(fn (HotelGuest $g) => $g->name() === $name);
    }

    /** Everything these tables, the change log, the notices and the sessions hold, as text. */
    protected function everything(): string
    {
        return (string) json_encode(array_map(fn (string $t) => DB::table($t)->get()->all(), ['hotel_guests', 'hotel_guest_papers', 'audit_logs', 'notifications', 'sessions', 'hotel_stay_changes']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function picture(string $name = 'id.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 900, 600);
    }

    protected function not(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (GuestException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** Opened, with no word missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/\b(hotel_guests|hotel_desk|hotel_papers)\.[a-z_]+(\.[a-z_]+)*/', strip_tags((string) $page->getContent()));
        // No mobile of a guest on any page of the desk.
        $this->assertStringNotContainsString('1711555222', (string) $page->getContent());
        $this->assertStringNotContainsString('১৭১১৫৫৫২২২', (string) $page->getContent());

        return $page;
    }

    /** In English, without a Bangla letter in the main part. */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->hotel->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
