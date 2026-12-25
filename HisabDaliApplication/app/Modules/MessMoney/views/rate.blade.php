{{-- M54.04 The meal rate and the account of everybody in a month. Needs $book (MonthBook::read), $changed and the month. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\MemberAccount; use App\Modules\MessMoney\Support\MonthBook; use App\Modules\MessMoney\Support\Months; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mess_money.rate.'.$k, $v); $closed = $book['closed']; $nobody = array_filter($book['costs'], fn ($c) => $c['nobody']);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    @include('mess_money::partials.nav', ['at' => 'rate'])
    @include('mess_money::partials.months', ['route' => 'panel.mess_rate.index'])
    <section class="card mb-4 max-w-3xl">
        <p class="text-sm text-gray-600">{{ $closed === null ? $w('so_far') : $w('rate').' · '.__('mess_money.closed_mark', ['day' => Display::date($closed->closed_at->timezone('Asia/Dhaka'))]) }}</p>
        @if ($book['rate_paisa'] === null)<p class="text-lg">{{ $w('no_rate') }}</p>@else<p class="text-3xl font-semibold">{{ Money::signed($book['rate_paisa']) }}</p><p class="text-sm text-gray-700">{{ $w('how', ['cost' => Money::signed($book['meal_costs']), 'meals' => MemberAccount::meals($book['units']), 'rate' => Money::signed($book['rate_paisa'])]) }}</p>@endif
        <p class="mt-2 text-sm">{{ $w('costs') }}: <strong>{{ Money::signed($book['total']) }}</strong></p>
        <p class="help">{{ $w('rounding') }}</p>
    </section>
    @if ($changed)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('changed') }}</p>@endif
    @if ($closed === null)
        @if ($book['open_days'] !== [])<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('open_days', ['n' => Display::number(count($book['open_days']))]) }}</p>@endif
        @if ($book['waiting'] !== [])<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('waiting', ['months' => implode(', ', array_map(Months::label(...), $book['waiting']))]) }}</p>@endif
        @if ($nobody !== [])<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('nobody', ['heads' => implode(', ', array_map(MonthBook::head(...), $nobody))]) }}</p>@endif
    @endif
    <section class="max-w-3xl"><h2 class="mb-2 font-semibold">{{ $w('people') }}</h2>
        @if ($book['people'] === [])<p class="card text-gray-600">{{ $w('none') }}</p>@else @include('mess_money::partials.people')@endif</section>
    <p class="mt-4 flex flex-wrap gap-3"><a class="btn-secondary" href="{{ route('panel.mess_months.show', $month) }}">{{ $closed === null ? $w('close') : $w('see') }}</a>@allowed('home.mess.account.manage')<a class="btn-link" href="{{ route('panel.mess_ways.edit') }}">{{ __('mess_money.nav.ways') }}</a>@endallowed</p>
</x-layouts.panel>
