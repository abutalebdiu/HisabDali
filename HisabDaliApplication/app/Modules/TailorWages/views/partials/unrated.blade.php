{{-- M62.04 Garments without a rate, with the way to set one. Needs $unrated ("garment|part" => pieces), $garments (id => name). Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
@if ($unrated !== [])
    <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm"><h2 class="text-base font-semibold">{{ __('tailor_wages.unrated.title') }}</h2><p class="help">{{ __('tailor_wages.unrated.help') }}</p>
        <ul class="mt-1">@foreach ($unrated as $what => $n) @php [$garment, $part] = explode('|', $what); @endphp<li class="flex items-center justify-between gap-3 py-1"><span>{{ $garments[$garment] ?? __('tailor_wages.gone') }} · {{ __('tailor_wage_rates.options.part.'.$part) }} ({{ __('tailor_orders.n_pieces', ['n' => Display::number($n)]) }})</span><a href="{{ route('panel.tailor_wage_rates.create', ['garment' => $garment, 'part' => $part]) }}" class="btn-link shrink-0">{{ __('tailor_wages.unrated.set') }}</a></li>@endforeach</ul></section>
@endif
