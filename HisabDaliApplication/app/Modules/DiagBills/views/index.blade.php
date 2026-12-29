{{-- M77.02 The bills of a day (/panel/diag_bills?day=, ?q=number). Needs what DiagBillController::index gives. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon; $open = $bills->filter->isOpen(); @endphp
<x-layouts.panel :title="__('diag_bills.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('diag_bills.title') }}</h1>
    @include('diag_bills::partials.nav', ['at' => 'index'])
    @if (! $listed)<p class="card mb-4 max-w-2xl text-sm text-gray-700">{{ __('diag_bills.tests_first') }} @allowed('health.diagnostic.test.manage')<a href="{{ route('panel.diag_tests.create') }}" class="underline">{{ __('diag_bills.buttons.tests') }}</a>@endallowed</p>
    @elseif (Access::allows('health.diagnostic.bill.record'))<p class="mb-4 max-w-2xl"><a href="{{ route('panel.diag_bills.create') }}" class="btn-primary w-full justify-center py-3 text-lg sm:w-auto">+ {{ __('diag_bills.buttons.new') }}</a></p>@endif
    <form method="GET" action="{{ route('panel.diag_bills.index') }}" class="mb-1 flex max-w-2xl gap-2"><input type="text" name="q" value="{{ $q }}" inputmode="numeric" autocomplete="off" class="input" placeholder="{{ __('diag_bills.search') }}" aria-label="{{ __('diag_bills.search') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('diag_bills.buttons.search') }}</button></form>
    @if ($missed)<p class="mb-2 max-w-2xl text-sm text-red-700">{{ __('diag_bills.not_found') }}</p>@endif
    @if ($seesNames && Route::has('panel.diag_patients.index'))<p class="mb-3 text-sm"><a href="{{ route('panel.diag_patients.index') }}" class="underline">{{ __('diag_bills.by_name') }}</a></p>@endif
    @if ($owed['n'] > 0)<p class="mb-3 max-w-2xl text-sm text-amber-800"><a href="{{ route('panel.diag_bills.owed') }}" class="underline">{{ __('diag_bills.owed_line', ['n' => Display::number($owed['n']), 'sum' => Money::show($owed['paisa'])]) }}</a></p>@endif
    <p class="mb-3 mt-4 flex max-w-2xl items-center justify-between gap-3 text-sm"><a href="{{ route('panel.diag_bills.index', ['day' => $before]) }}" class="btn-secondary" aria-label="{{ Display::date(Carbon::parse($before)) }}">←</a><strong class="text-base">{{ $day === $today ? __('diag_bills.today').', ' : '' }}{{ Display::date(Carbon::parse($day)) }}</strong>@if ($after)<a href="{{ route('panel.diag_bills.index', ['day' => $after]) }}" class="btn-secondary" aria-label="{{ Display::date(Carbon::parse($after)) }}">→</a>@else<span class="w-10"></span>@endif</p>
    @if ($bills->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('diag_bills.none') }}</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($bills as $bill)@include('diag_bills::partials.row')@endforeach
            <li class="flex justify-between gap-3 bg-gray-50 px-4 py-2 font-semibold"><span>{{ __('diag_bills.list.sum', ['n' => Display::number($open->count())]) }}</span><span class="tabular-nums">{{ Money::show((int) $open->sum('net_paisa')) }}</span></li></ul>
        @unless ($seesNames)<p class="help max-w-2xl">{{ __('diag_bills.no_names') }}</p>@endunless
    @endif
</x-layouts.panel>
