{{-- M67.05 Goods without a rate, with the way to set one. Needs $unrated (item id => [item, n]). Added by hand (batch 40). --}}
@php use App\Support\Display; @endphp
@if ($unrated !== [])
    <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm"><h2 class="text-base font-semibold">{{ __('baker_wages.unrated.title') }}</h2><p class="help">{{ __('baker_wages.unrated.help') }}</p>
        <ul class="mt-1">@foreach ($unrated as $id => $u)<li class="flex items-center justify-between gap-3 py-1"><span>{{ $u['item']?->name ?? __('baker_wages.gone') }} ({{ __('baker_wages.n_batches', ['n' => Display::number($u['n'])]) }})</span>@allowed('commerce.bakery.wage.manage')<a href="{{ route('panel.baker_wage_rates.create', ['item' => $id]) }}" class="btn-link shrink-0">{{ __('baker_wages.unrated.set') }}</a>@endallowed</li>@endforeach</ul></section>
@endif
