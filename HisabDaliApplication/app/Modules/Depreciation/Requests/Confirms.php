<?php

namespace App\Modules\Depreciation\Requests;

/** M33.05 A form that first shows what it would do: the same boxes come again with a tick. Added by hand (batch 25). */
trait Confirms
{
    public function confirmed(): bool
    {
        return $this->boolean('confirmed');
    }

    /** What was typed, cleaned, for the hidden boxes of the second page. @return array<string, string> */
    public function again(): array
    {
        return array_map(fn (mixed $v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, array_filter($this->validated(), fn (mixed $v, string $k) => $k !== 'confirmed' && $v !== null && ! is_array($v), ARRAY_FILTER_USE_BOTH));
    }
}
