{{-- M30.02 What may not be sold yet after a medicine. Needs $waiting (Records::waiting); $short for lists. Added by hand (batch 25). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $short ??= false; @endphp
@foreach ($waiting as $what => $w)
    <p @class(['text-red-700', 'mt-1 text-xs font-medium' => $short, 'mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm' => ! $short])>{{ __($short ? 'livestock.waiting_short' : 'livestock.waiting', ['what' => __('livestock.waits.'.$what), 'day' => Display::date(CarbonImmutable::parse($w['until'])), 'medicine' => $w['medicine'] !== '' ? $w['medicine'] : __('livestock.records.treatment')]) }}</p>
@endforeach
