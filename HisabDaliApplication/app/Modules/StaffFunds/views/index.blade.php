{{-- M79.10 Tax, provident fund and gratuity at a glance (/panel/staff_funds). Needs $set, $taxLeft, $taxYear, $pfHeld, $pfFund, $aside, $due. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    $cards = [
        'tax' => ['route' => 'panel.staff_funds.tax.index', 'figures' => ['tax_left' => $taxLeft]],
        'pf' => ['route' => 'panel.staff_funds.pf.index', 'figures' => ['held' => $pfHeld, 'fund' => $pfFund]],
        'gratuity' => ['route' => 'panel.staff_funds.gratuity.index', 'figures' => ['due' => $due, 'aside' => $aside]],
    ];
@endphp
<x-layouts.panel :title="__('staff_funds.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_funds.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('staff_funds.intro') }}</p>
    @include('staff_funds::partials.nav', ['at' => 'home'])
    <div class="grid gap-4 lg:grid-cols-3">
        @foreach ($cards as $part => $card)
            @php $on = (int) $set[$part.'_on'] === 1; @endphp
            <section class="card !mt-0" aria-labelledby="part-{{ $part }}">
                <h2 id="part-{{ $part }}" class="mb-2 flex items-center justify-between gap-2 font-semibold">{{ __('staff_funds.parts.'.$part) }} <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-100 text-emerald-800' => $on, 'bg-gray-100 text-gray-600' => ! $on])>{{ __($on ? 'staff_funds.on' : 'staff_funds.off') }}</span></h2>
                @if ($on || array_sum($card['figures']) > 0)<dl class="mb-3 space-y-1 text-sm">@foreach ($card['figures'] as $key => $paisa)<div class="flex justify-between gap-2"><dt class="text-gray-600">{{ __('staff_funds.home.'.$key) }}</dt><dd class="whitespace-nowrap font-semibold">{{ Money::show($paisa) }}</dd></div>@endforeach</dl>
                @else<p class="mb-3 text-sm text-gray-600">{{ __('staff_funds.off_help') }}</p>@endif
                @if ($part === 'tax' && $on && ! $taxYear?->isConfirmed())<p class="mb-3 text-xs text-amber-800">{{ __($taxYear ? 'salary_tax.rates_open' : 'salary_tax.no_year') }}</p>@endif
                <div class="flex flex-wrap gap-2"><a href="{{ route($card['route']) }}" class="btn-secondary">{{ __('staff_funds.open') }}</a>@allowed('hr.fund.manage')<a href="{{ route('panel.staff_funds.settings', ['part' => $part]) }}" class="btn-link">{{ __('staff_funds.to_settings') }}</a>@endallowed</div>
            </section>
        @endforeach
    </div>
</x-layouts.panel>
