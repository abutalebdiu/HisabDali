{{-- M42.03 Bills of a day (/panel/salon_bills?day=…&q=…). Needs $bills, $day, $today, $words, $sums, $nameless. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $date = Carbon::parse($day); @endphp
<x-layouts.panel :title="__('salon_bills.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_bills.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_bills.intro') }}</p></div>
        @allowed('service.salon.bill.create')<a href="{{ route('panel.salon_bills.create') }}" class="btn-primary">+ {{ __('salon_bills.new') }}</a>@endallowed
    </div>
    @if ($nameless > 0)@allowed('service.salon.bill.create')<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><a href="{{ route('panel.salon_bills.staff.index') }}" class="font-medium underline">{{ __('salon_bills.nameless', ['n' => Display::number($nameless)]) }}</a></p>@endallowed @endif

    <form method="GET" action="{{ route('panel.salon_bills.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3">
        <a href="{{ route('panel.salon_bills.index', ['day' => $date->copy()->subDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('salon_bills.day_before') }}">←</a>
        <div class="min-w-0 flex-1 sm:flex-none"><label for="bill_day" class="label">{{ __($day === $today ? 'salon_bills.today' : 'salon_bills.day') }}</label><input type="date" id="bill_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
        @if ($day < $today)<a href="{{ route('panel.salon_bills.index', ['day' => $date->copy()->addDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('salon_bills.day_after') }}">→</a>@endif
        <div class="basis-full sm:basis-auto"><label for="bill_q" class="label">{{ __('salon_bills.search') }}</label><input type="search" id="bill_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('salon_bills.open') }}</button>
    </form>

    @if ($words === '')
        <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
            <div class="card !p-3"><dt class="text-gray-600">{{ __('salon_bills.sums.bills') }}</dt><dd class="text-lg font-semibold">{{ Display::number((int) $sums->bills) }}</dd></div>
            <div class="card !p-3"><dt class="text-gray-600">{{ __('salon_bills.sums.total') }}</dt><dd class="text-lg font-semibold">{{ Money::show((int) $sums->total) }}</dd></div>
            @if ((int) $sums->package > 0)<div class="card !p-3"><dt class="text-gray-600">{{ __('salon_bills.sums.package') }}</dt><dd class="text-lg font-semibold">{{ Money::show((int) $sums->package) }}</dd></div>@endif
        </dl>
    @endif

    @if ($bills->isEmpty())<p class="card text-gray-600">{{ __($words === '' ? 'salon_bills.none' : 'salon_bills.none_search') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($bills as $bill)
                <li><a href="{{ route('panel.salon_bills.show', $bill) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $bill->customerLabel() }}</span>@unless ($bill->stands()) <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs text-red-800">{{ __('salon_bills.reversed') }}</span>@endunless
                        <span class="block text-sm text-gray-700">{{ $bill->lines->map(fn ($l) => $l->name.($l->staff ? ' ('.$l->staff->name.')' : ''))->implode(', ') }}</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($bill->total_paisa) }}</span><span class="block text-xs text-gray-600">{{ Display::digits($bill->number()) }}@if ($words !== '') · {{ Display::date($bill->day) }}@endif</span></span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $bills->links() }}</div>
    @endif
</x-layouts.panel>
