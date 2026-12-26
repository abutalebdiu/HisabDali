{{-- M63.01 The numbers under one line of a memo, receipt or return. Needs $numbers (LineNumbers::of), $lineId. Written by hand (batch 38). --}}
@if (! empty($numbers[(string) $lineId]))<span class="serials" style="display:block;font-size:.85em;word-break:break-all">{{ __('serials.under') }}: {{ implode(', ', $numbers[(string) $lineId]) }}</span>@endif
