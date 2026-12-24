{{-- M52.06 The three lists of a year as big buttons. Needs $year, $part. Added by hand (batch 32). --}}
@php use App\Modules\HomeTax\Support\TaxSheets; use App\Modules\HomeTax\Support\TaxForm; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<a href="{{ route('panel.home_tax.show', $year) }}" class="btn-link !px-0 text-sm">← {{ __('home_tax.back_year', ['year' => TaxForm::name($year)]) }}</a>
<h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('home_tax.parts.'.$part) }}</h1>
<p class="mb-3 text-sm text-gray-600">{{ TaxForm::span($year) }}</p>
<nav class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm" aria-label="{{ __('home_tax.steps') }}">
    @foreach (TaxSheets::PARTS as $p)<a href="{{ route('panel.home_tax.edit', [$year, $p]) }}" @if ($p === $part) aria-current="page" @endif @class(['shrink-0 rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $p === $part, 'border-gray-200 bg-white text-gray-700' => $p !== $part])>{{ __('home_tax.parts.'.$p) }}</a>@endforeach
</nav>
@include('home_tax::partials.about')
<p class="mb-3 text-sm text-gray-700">{{ __('home_tax.parts_help.'.$part, ['day' => Display::date(CarbonImmutable::parse($f['until']))]) }}</p>
@if ($errors->any())<p class="card mb-3 !border-rose-300 bg-rose-50 text-sm text-rose-800" role="alert">{{ $errors->first() }}</p>@endif
