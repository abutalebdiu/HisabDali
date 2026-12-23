{{-- M43.02 All prices of a laundry on one page. Needs $garments, $works, $kilos, $prices, $rules. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryPrices\Support\Prices; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('service.laundry.price.manage');
    $taka = fn (string $work, string $garment) => isset($prices[$work][$garment]) ? Display::number(rtrim(rtrim(Money::toTaka($prices[$work][$garment]), '0'), '.')) : '';
    $ready = ($garments->isNotEmpty() && $works->isNotEmpty()) || $kilos->isNotEmpty();
@endphp
<x-layouts.panel :title="__('laundry_prices.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_prices.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_prices.intro') }}</p>
    @include('laundry_prices::partials.nav', ['at' => 'prices'])

    <div class="mb-4 flex flex-wrap gap-2">
        @if ($may)<a href="{{ route('panel.laundry_prices.samples') }}" @class(['btn-primary' => ! $ready, 'btn-secondary' => $ready])>{{ __('laundry_prices.samples.title') }}</a>@endif
        @if ($prices !== [])<a href="{{ route('panel.laundry_prices.print') }}" class="btn-secondary">{{ __('laundry_prices.print.open') }}</a>@endif
    </div>

    @if (! $ready)
        <p class="card text-gray-600">{{ __('laundry_prices.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.laundry_prices.save') }}" novalidate>
            @csrf @method('PUT')
            @error('prices.*')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
            @error('prices.*.*')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
            @if ($garments->isNotEmpty() && $works->isNotEmpty())
                <div class="card mb-4 overflow-x-auto !p-0">
                    <table class="table">
                        <thead><tr><th class="sticky left-0 z-10 bg-white">{{ __('laundry_garments.singular') }}</th>@foreach ($works as $work)<th class="whitespace-nowrap">{{ $work->label() }} (৳)</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($garments as $garment)
                                <tr>
                                    <th scope="row" class="sticky left-0 z-10 bg-white text-left font-medium">{{ $garment->label() }}</th>
                                    @foreach ($works as $work)
                                        @php $w = (string) $work->getKey(); $g = (string) $garment->getKey(); $at = "prices.$w.$g"; @endphp
                                        <td>
                                            @if ($may)<input type="text" inputmode="decimal" name="prices[{{ $w }}][{{ $g }}]" value="{{ old($at, $taka($w, $g)) }}" aria-label="{{ $garment->label() }}, {{ $work->label() }}" maxlength="12" @class(['input !w-24', 'input-error' => $errors->has($at)])>
                                            @else{{ isset($prices[$w][$g]) ? Money::show($prices[$w][$g]) : '-' }}@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($kilos->isNotEmpty())
                <section class="card mb-4 max-w-xl"><h2 class="mb-2 font-semibold">{{ __('laundry_prices.by_kilo') }}</h2>
                    @foreach ($kilos as $work)
                        @php $w = (string) $work->getKey(); $at = "prices.$w.kg"; @endphp
                        <div class="flex items-center justify-between gap-3 border-t border-gray-100 py-2"><label for="kg_{{ $w }}">{{ $work->label() }}</label>
                            @if ($may)<input type="text" inputmode="decimal" id="kg_{{ $w }}" name="prices[{{ $w }}][kg]" value="{{ old($at, $taka($w, '')) }}" maxlength="12" @class(['input !w-28', 'input-error' => $errors->has($at)])>
                            @else<span>{{ isset($prices[$w]['']) ? Money::show($prices[$w]['']) : '-' }}</span>@endif</div>
                    @endforeach
                </section>
            @endif
            @if ($may)
                <p class="help mb-2">{{ __('laundry_prices.empty_help') }}</p>
                <button type="submit" class="btn-primary">{{ __('laundry_prices.save') }}</button>
            @endif
        </form>
    @endif

    <section class="card mt-6 max-w-xl text-sm"><h2 class="mb-1 text-base font-semibold">{{ __('laundry_prices.express.title') }}</h2>
        @forelse ($rules as $rule)<p class="flex justify-between gap-3 border-t border-gray-100 py-1.5"><span>{{ Prices::ruleName($rule) }}</span><span class="font-medium">{{ $rule['type'] === 'percent' ? __('laundry_prices.express.percent', ['n' => Display::quantity($rule['value'] / 100)]) : Money::show($rule['value']) }}</span></p>
        @empty<p class="text-gray-600">{{ __('laundry_prices.express.none') }}</p>@endforelse
        @if ($may)<p class="mt-2"><a href="{{ route('panel.laundry_prices.settings') }}" class="btn-link !px-0">{{ __('laundry_prices.express.set') }}</a></p>@endif
    </section>
</x-layouts.panel>
