{{-- M64.05 On the common page of a quotation: the way back to the page made for big orders. Needs $quotation. Added by hand (batch 39). --}}
@php $big = \App\Modules\BuildQuotes\Support\Quotes::of((string) $quotation->id); @endphp
@if ($big !== null)<a href="{{ route('panel.build_quotes.show', $big->id) }}" class="btn-secondary w-full justify-center print:hidden">{{ __('build_quotes.back') }}</a>@endif
