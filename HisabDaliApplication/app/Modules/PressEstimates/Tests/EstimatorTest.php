<?php

namespace App\Modules\PressEstimates\Tests;

use App\Modules\PressEstimates\Support\Estimator;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\PressRates\Tests\PressSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.02 From the answers to the price; every sum was worked out by hand first. Added by hand (batch 28). */
class EstimatorTest extends TestCase
{
    use EstimateHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    /** @return array<string, mixed> */
    private function work(array $data): array
    {
        return Estimator::work($this->press->fresh(), $data)['result'];
    }

    /** @return array<string, int> */
    private function costs(array $option): array
    {
        return array_column($option['costs'], 'paisa', 'key');
    }

    public function test_a_leaflet_for_two_quantities(): void
    {
        $r = $this->work($this->leaflet());
        $this->assertTrue($r['ok']);
        $this->assertSame([], $r['missing']);
        // The sheet is cut in two, four on each half; 4+4 is eight plates and four runs.
        $this->assertSame([4, 2, 8, 4], [$r['parts']['main']['ups'], $r['parts']['main']['cuts'], $r['parts']['main']['plates'], $r['parts']['main']['passes']]);
        $this->assertSame([310, 155, 1240], [$r['options'][0]['sheets']['main']['all'], $r['options'][0]['sheets']['main']['full'], $r['options'][0]['sheets']['main']['impressions']]);
        // 155 x 4; 8 x 200; 1.24 x 300; 2.48 x 50; 93.5 thousand square inches x 10; 150; 300 + 1.5 x 100; 500.
        $this->assertSame(['paper_main' => 62000, 'plate_main' => 160000, 'run_main' => 37200, 'ink_main' => 12400, 'finish_0' => 93500, 'finish_1' => 15000, 'labour' => 45000, 'design' => 50000], $this->costs($r['options'][0]));
        // ৳4,751 and 25% is ৳5,938.75, up to the whole taka.
        $this->assertSame([475100, 593900, 118800, 594], [$r['options'][0]['cost'], $r['options'][0]['price'], $r['options'][0]['profit'], $r['options'][0]['each']]);
        $this->assertSame([662200, 827800], [$r['options'][1]['cost'], $r['options'][1]['price']]);
    }

    public function test_a_book_with_a_cover_of_another_paper(): void
    {
        $r = $this->work($this->leaflet(['kind' => 'book', 'width' => '5.5', 'height' => '8.5', 'pages' => 96, 'spine' => '0.5', 'quantities' => [500], 'hours' => null, 'design_paisa' => null, 'parts' => [
            'main' => ['paper_id' => (string) $this->offset->getKey(), 'machine_id' => (string) $this->big->getKey(), 'front' => 1, 'back' => 1], 'cover' => ['paper_id' => (string) $this->card->getKey(), 'machine_id' => (string) $this->two->getKey(), 'front' => 4, 'back' => 0]],
            'finishes' => [['id' => (string) $this->binding->getKey(), 'times' => 1], ['id' => (string) $this->lamination->getKey(), 'times' => 1]]]));
        // 48 leaves, 16 on a whole sheet: three sets of plates for both sides.
        $this->assertSame([48, 16, 1, 3, 6], [$r['parts']['main']['per'], $r['parts']['main']['ups'], $r['parts']['main']['cuts'], $r['parts']['main']['forms'], $r['parts']['main']['plates']]);
        // The cover is 11.5 x 8.5, two on half a sheet of 22 x 28.
        $this->assertSame([11500, 2, 2, 4], [$r['parts']['cover']['w'], $r['parts']['cover']['ups'], $r['parts']['cover']['cuts'], $r['parts']['cover']['plates']]);
        $o = $r['options'][0];
        $this->assertSame([1845, 3690, 155, 620], [$o['sheets']['main']['full'], $o['sheets']['main']['impressions'], $o['sheets']['cover']['full'], $o['sheets']['cover']['impressions']]);
        $this->assertSame(['paper_main' => 738000, 'plate_main' => 180000, 'run_main' => 184500, 'ink_main' => 14760, 'paper_cover' => 310000, 'plate_cover' => 80000, 'run_cover' => 18600, 'ink_cover' => 6200, 'finish_0' => 250000, 'finish_1' => 48875, 'labour' => 30000], $this->costs($o));
        $this->assertSame([1860935, 2326200], [$o['cost'], $o['price']]);
    }

    public function test_cash_memos_and_the_paper_of_the_customer(): void
    {
        $r = $this->work($this->leaflet(['kind' => 'memo', 'width' => '5.5', 'height' => '8.5', 'leaves' => 50, 'copies' => 2, 'quantities' => [100], 'hours' => null, 'design_paisa' => null, 'finishes' => [['id' => (string) $this->numbering->getKey(), 'times' => 50]],
            'parts' => ['main' => ['paper_id' => (string) $this->offset->getKey(), 'machine_id' => (string) $this->two->getKey(), 'front' => 1, 'back' => 0, 'own_paper' => true]]]));
        // 100 books x 50 leaves x 2 = 10,000 leaves, eight at once: 1,250 sheets, one plate.
        $this->assertSame([8, 1, 1250, 1350], [$r['parts']['main']['ups'], $r['parts']['main']['plates'], $r['options'][0]['sheets']['main']['net'], $r['options'][0]['sheets']['main']['all']]);
        $this->assertSame([0, 30000], [$this->costs($r['options'][0])['paper_main'], $this->costs($r['options'][0])['finish_0']]);
    }

    public function test_sizes_in_centimetres_and_the_whole_thousand(): void
    {
        $cm = $this->leaflet(['unit' => 'cm', 'width' => '21.59', 'height' => '27.94']);
        $this->assertSame(593900, $this->work($cm)['options'][0]['price']);
        PressSettings::save($this->press, ['full_thousand' => true, 'round_paisa' => 5000]);
        $o = $this->work($cm)['options'][0];
        // 1,240 impressions cost as much as 2,000: ৳600; ৳4,979 and 25% = ৳6,223.75, up to ৳50.
        $this->assertSame([60000, 497900, 625000], [$this->costs($o)['run_main'], $o['cost'], $o['price']]);
    }

    public function test_a_figure_written_by_hand_counts_and_is_marked(): void
    {
        $r = $this->work($this->leaflet(['quantities' => [1000], 'typed' => ['parts' => ['main' => ['ups' => 5, 'plates' => 4, 'waste_bp' => 0]], 'q' => [0 => ['cost' => ['labour' => 20000], 'price' => 500000]]]]));
        // Five at once: 200 sheets and 50 to set up; 125 whole ones.
        $this->assertSame([['ups', 'plates', 'waste_bp'], 4, 8, 250, 125], [$r['parts']['main']['typed'], $r['parts']['main']['auto']['ups'], $r['parts']['main']['auto']['plates'], $r['options'][0]['sheets']['main']['all'], $r['options'][0]['sheets']['main']['full']]);
        $labour = collect($r['options'][0]['costs'])->firstWhere('key', 'labour');
        $this->assertSame([45000, 20000, true], [$labour['auto'], $labour['paisa'], $labour['typed']]);
        $this->assertSame([500000, true, 80000], [$r['options'][0]['price'], $r['options'][0]['price_typed'], $this->costs($r['options'][0])['plate_main']]);
        // Sheets and impressions of one quantity.
        $o = $this->work($this->leaflet(['typed' => ['parts' => [], 'q' => [1 => ['sheets' => ['main' => 300], 'impressions' => ['main' => 3000]]]]]))['options'];
        $this->assertSame([155, 300, 600, 3000, 120000, 90000], [$o[0]['sheets']['main']['full'], $o[1]['sheets']['main']['full'], $o[1]['sheets']['main']['all'], $o[1]['sheets']['main']['impressions'], $this->costs($o[1])['paper_main'], $this->costs($o[1])['run_main']]);
        // Another cut than the machine asks for.
        $part = $this->work($this->leaflet(['typed' => ['parts' => ['main' => ['cuts' => 4]], 'q' => []]]))['parts']['main'];
        $this->assertSame([4, 2, null], [$part['cuts'], $part['ups'], $part['auto']['cuts']]);
    }

    public function test_a_rate_nobody_wrote_is_named_and_never_zero(): void
    {
        $paper = Rates::save($this->press, 'papers', null, ['name' => 'নতুন কাগজ', 'width' => '23', 'height' => '36', 'price_per' => 'ream']);
        $machine = Rates::save($this->press, 'machines', null, ['name' => 'নতুন মেশিন', 'max_width' => '18', 'max_height' => '23', 'colours' => 2, 'plate_paisa' => 0]);
        PressSettings::save($this->press, ['profit_bp' => null, 'labour_job_paisa' => null, 'labour_hour_paisa' => null]);
        $data = $this->leaflet(['quantities' => [1000], 'finishes' => [], 'parts' => ['main' => ['paper_id' => (string) $paper->getKey(), 'machine_id' => (string) $machine->getKey(), 'front' => 1, 'back' => 0]]]);
        $r = $this->work($data);
        $this->assertFalse($r['ok']);
        $this->assertEqualsCanonicalizing(['setup', 'waste', 'paper', 'run', 'ink', 'labour_job', 'labour_hour', 'profit'], array_column($r['missing'], 'key'));
        $this->assertSame([null, null, 0], [$r['options'][0]['price'], $r['options'][0]['cost'], $this->costs($r['options'][0])['plate_main']]);
        // With a price written by hand there is a price; what is missing is still said, and the cost stays unknown.
        $r = $this->work(['typed' => ['parts' => [], 'q' => [0 => ['price' => 300000]]]] + $data);
        $this->assertSame([true, 300000, null, null], [$r['ok'], $r['options'][0]['price'], $r['options'][0]['cost'], $r['options'][0]['profit']]);
        $this->assertNotContains('profit', array_column($r['missing'], 'key'));
    }

    public function test_what_cannot_be_made_is_refused(): void
    {
        $why = function (array $more): string {
            try {
                $this->work($this->leaflet($more));
            } catch (PressException $e) {
                return $e->reason;
            }

            return 'none';
        };
        $main = ['paper_id' => (string) $this->offset->getKey(), 'machine_id' => (string) $this->two->getKey(), 'front' => 4, 'back' => 4];
        $this->assertSame(['too_big', 'size', 'quantity', 'colours', 'pages', 'leaves', 'paper', 'machine', 'finish', 'too_large'], [
            $why(['width' => '20', 'height' => '30']), $why(['width' => null]), $why(['quantities' => []]), $why(['parts' => ['main' => ['front' => 0, 'back' => 0] + $main]]), $why(['kind' => 'book']), $why(['kind' => 'memo']),
            $why(['parts' => ['main' => ['paper_id' => $this->key()] + $main]]), $why(['parts' => ['main' => ['machine_id' => (string) $this->offset->getKey()] + $main]]), $why(['finishes' => [['id' => $this->key(), 'times' => 1]]]),
            $why(['kind' => 'memo', 'leaves' => 1000, 'copies' => 10, 'quantities' => [10000000], 'finishes' => [['id' => (string) $this->lamination->getKey(), 'times' => 1000]]]),
        ]);
    }

    public function test_the_rates_of_another_press_are_not_there(): void
    {
        $data = $this->leaflet();
        ['business' => $other] = $this->signInOwner('printing');
        $this->expectException(PressException::class);
        Estimator::work($other, $data);
    }
}
