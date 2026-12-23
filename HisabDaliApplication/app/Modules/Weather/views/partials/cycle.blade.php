{{-- M28.01 One line on the page of a crop cycle: the rain that had been told for the last days and for the next ones, at the place of its plot. Needs $cycle. Nothing when M28 is off or nothing is known. Added by hand (batch 25). --}}
@php $line = \App\Modules\Weather\Support\CycleLine::of($cycle); @endphp
@if ($line !== null)
    <p class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-gray-700"><span class="font-medium">{{ __('weather.cycle.title') }}, {{ $line['place'] }}:</span> {{ implode(' ', $line['words']) }}@if ($line['sample']) {{ __('weather.sample') }}@endif <a href="{{ $line['url'] }}" class="whitespace-nowrap text-emerald-700 underline">{{ __('weather.cycle.link') }}</a></p>
@endif
