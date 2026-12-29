{{-- M78.02 "চিকিৎসার কাগজ": the paper for the owner of the animal (A5 or A4): clinic, vet, animal, advice in the vet's own words. No mobile, no sums. Needs $business, $visit, $set. Added by hand (batch 45). --}}
@php use App\Support\Display; $trim = fn ($v) => rtrim(rtrim((string) $v, '0'), '.'); $hold = collect(['milk' => $visit->milk_days, 'meat' => $visit->meat_days, 'egg' => $visit->egg_days])->filter(); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('vet_visits.paper.title').' · '.$visit->label(), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-2xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.vet_visits.show', $visit) }}" class="btn-link !px-0">← {{ __('vet_visits.paper.back') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('vet_fees.paper.print') }}</button></div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3"><p class="text-2xl font-bold">{{ $business->name }}</p>@if ($visit->vet_name)<p class="text-lg">{{ $visit->vet_name }}@if ($visit->vet_reg)<span class="block text-sm">{{ __('vet_visits.paper.reg', ['no' => $visit->vet_reg]) }}</span>@endif</p>@endif<p class="mt-1 text-sm">{{ __('vet_visits.paper.title') }} · {{ $visit->label() }} · {{ Display::date($visit->day) }}</p></header>
        <p class="mb-1"><span class="text-gray-600">{{ __('vet_visits.paper.owner') }}:</span> {{ $visit->party?->name }}@if ($visit->party?->village), {{ $visit->party->village }}@endif</p>
        <ul class="mb-4">@foreach ($visit->animals as $animal)<li><span class="text-gray-600">{{ __('vet_visits.paper.animal') }}:</span> {{ collect([$animal->label(), filled($animal->name) ? $animal->tag : null, $animal->ageText($visit->day->toDateString()), $animal->pivot->weight_kg === null ? null : __('vet_visits.fields.weight').' '.Display::number($trim($animal->pivot->weight_kg)), $animal->pivot->temperature === null ? null : __('vet_visits.fields.temperature').' '.Display::number($trim($animal->pivot->temperature))])->filter()->implode(' · ') }}</li>@endforeach</ul>
        @foreach (array_filter(['found' => $visit->found, 'treatment' => $visit->treatment], fn ($v) => filled($v)) as $key => $text)<section class="mb-3"><h2 class="font-semibold">{{ __('vet_visits.fields.'.$key) }}</h2><p class="whitespace-pre-line">{{ $text }}</p></section>@endforeach
        @if ($visit->medicines->isNotEmpty())<section class="mb-3"><h2 class="font-semibold">{{ __('vet_visits.paper.medicines') }}</h2><ol class="list-decimal pl-6">@foreach ($visit->medicines as $m)<li class="py-1"><span class="font-medium">{{ $m->name }}</span>@if (filled($m->how_much) || filled($m->how_often) || $m->days !== null)<span class="block text-sm">{{ collect([$m->how_much, $m->how_often, $m->days === null ? null : __('vet_visits.paper.days', ['n' => Display::number($m->days)])])->filter()->implode(' · ') }}</span>@endif</li>@endforeach</ol></section>@endif
        @if ($hold->isNotEmpty())<section class="mb-3 rounded border-2 border-gray-800 p-3"><h2 class="font-semibold">{{ __('vet_visits.paper.withhold') }}</h2><ul>@foreach ($hold as $kind => $n)<li>{{ __('vet_visits.kinds.'.$kind) }}: {{ __('vet_visits.show.until', ['n' => Display::number($n), 'day' => Display::date($visit->day->copy()->addDays($n))]) }}</li>@endforeach</ul></section>@endif
        @if ($visit->come_on)<p class="mb-3 font-semibold">{{ __('vet_visits.paper.come') }}: {{ Display::date($visit->come_on) }}</p>@endif
        <p class="mt-12 text-right">____________________<br>{{ __('vet_visits.paper.sign') }}</p>
        @if (filled($set['paper_words']))<footer class="mt-6 whitespace-pre-line border-t border-gray-300 pt-2 text-sm">{{ $set['paper_words'] }}</footer>@endif
    </main>
</body>
</html>
