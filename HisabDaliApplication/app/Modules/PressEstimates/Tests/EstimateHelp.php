<?php

namespace App\Modules\PressEstimates\Tests;

use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressEstimates\Support\Estimates;

/** M46.02 Answers of the estimate page for the tests, with PressSetup. Added by hand (batch 28). */
trait EstimateHelp
{
    /**
     * A leaflet of 8.5 x 11 inch, 4+4, on offset 23 x 36 and the two colour machine: ৳5,939 for 1,000 and ৳8,278
     * for 2,000 (worked out in EstimatorTest).
     *
     * @return array<string, mixed>
     */
    protected function leaflet(array $more = []): array
    {
        return array_replace(['kind' => 'leaflet', 'name' => 'ভর্তি লিফলেট', 'unit' => 'in', 'width' => '8.5', 'height' => '11', 'gap' => '0.125', 'quantities' => [1000, 2000],
            'parts' => ['main' => ['paper_id' => (string) $this->offset->getKey(), 'machine_id' => (string) $this->two->getKey(), 'front' => 4, 'back' => 4, 'own_paper' => false]],
            'finishes' => [['id' => (string) $this->lamination->getKey(), 'times' => 1], ['id' => (string) $this->cutting->getKey(), 'times' => 1]], 'hours' => '1.5', 'design_paisa' => 50000, 'typed' => ['parts' => [], 'q' => []]], $more);
    }

    protected function estimate(array $data = [], array $about = []): PressEstimate
    {
        return Estimates::save($this->press, null, $this->leaflet($data), $about + ['form_key' => $this->key(), 'party_id' => (string) $this->school->getKey()], $this->pressUserId, true);
    }

    /** The same leaflet as the page sends it. @return array<string, mixed> */
    protected function leafletForm(array $more = []): array
    {
        return array_replace(['form_key' => $this->key(), 'kind' => 'leaflet', 'name' => 'ভর্তি লিফলেট', 'unit' => 'in', 'width' => '৮.৫', 'height' => '১১', 'gap' => '০.১২৫', 'quantities' => ['১০০০', '২,০০০', ''],
            'parts' => ['main' => ['paper_id' => (string) $this->offset->getKey(), 'machine_id' => (string) $this->two->getKey(), 'front' => '৪', 'back' => '৪']],
            'finishes' => [['id' => (string) $this->lamination->getKey(), 'times' => ''], ['id' => (string) $this->cutting->getKey(), 'times' => '১'], ['id' => '', 'times' => '']], 'hours' => '১.৫', 'design' => '৫০০', 'own' => [['name' => '', 'amount' => '']], 'party_id' => (string) $this->school->getKey()], $more);
    }
}
