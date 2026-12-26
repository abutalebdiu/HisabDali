<?php

namespace App\Modules\MillRuns\Requests;

use App\Modules\MillRuns\Support\MillSettings;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;

/** M61.01 A weight typed as maunds and kilos, or only one of them; and a day in Bangla or English digits. Added by hand (batch 37). */
trait WeighsMill
{
    /** Rules of the two boxes; noWeight() says when both are empty. @return array<string, list<mixed>> */
    private function weightRules(string $at): array
    {
        $most = (int) MillSettings::get('kg_max');

        return [$at.'maunds' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:'.intdiv($most, 40)], $at.'kilos' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:'.$most]];
    }

    /** Thousandths of a kilo; one maund is $maund of them. */
    public function weight(string $at, int $maund): int
    {
        $read = fn (string $k) => is_string($v = $this->input($at.$k)) || is_numeric($v) ? Num::parse((string) $v, Num::QTY) : 0;

        return Num::mulDiv($read('maunds'), $maund, 1000) + $read('kilos');
    }

    private function noWeight(string $at): bool
    {
        return (float) $this->input($at.'maunds') <= 0 && (float) $this->input($at.'kilos') <= 0;
    }

    private function readDay(string $key = 'day'): void
    {
        is_string($this->input($key)) && $this->merge([$key => trim((string) BanglaInput::digits($this->input($key)))]);
    }

    private static function milli(mixed $value): int
    {
        return blank($value) ? 0 : Num::parse((string) $value, Num::QTY);
    }
}
