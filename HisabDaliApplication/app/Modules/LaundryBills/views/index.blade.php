{{-- M43.05 Bills of a day (/panel/laundry_bills?day=…&q=…). Needs $bills, $figures (by order), $day, $today, $words, $sums, $waiting. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $date = Carbon::parse($day); @endphp
<x-layouts.panel :title="__('laundry_bills.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_bills.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_bills.intro') }}</p>
    @include('laundry_bills::partials.nav', ['at' => 'bills'])

    <form method="GET" action="{{ route('panel.laundry_bills.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3">
        <a href="{{ route('panel.laundry_bills.index', ['day' => $date->copy()->subDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('laundry_bills.day_before') }}">←</a>
        <div class="min-w-0 flex-1 sm:flex-none"><label for="bill_day" class="label">{{ __($day === $today ? 'laundry_bills.today' : 'laundry_bills.day') }}</label><input type="date" id="bill_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
        @if ($day < $today)<a href="{{ route('panel.laundry_bills.index', ['day' => $date->copy()->addDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('laundry_bills.day_after') }}">→</a>@endif
        <div class="basis-full sm:basis-auto"><label for="bill_q" class="label">{{ __('laundry_bills.search') }}</label><input type="search" id="bill_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('laundry_bills.open') }}</button>
    </form>

    @if ($waiting > 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><a href="{{ route('panel.laundry_bills.waiting') }}" class="font-medium underline">{{ __('laundry_bills.nav.waiting') }}: {{ Display::number($waiting) }}</a></p>@endif
    @if ($words === '')
        <dl class="mb-3 grid grid-cols-3 gap-2 text-sm">
            <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_bills.sums.bills') }}</dt><dd class="text-lg font-semibold">{{ Display::number((int) $sums->bills) }}</dd></div>
            <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_bills.sums.total') }}</dt><dd class="text-lg font-semibold">{{ Money::show((int) $sums->total) }}</dd></div>
            <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_bills.sums.advance') }}</dt><dd class="text-lg font-semibold">{{ Money::show((int) $sums->advance) }}</dd></div>
        </dl>
    @endif

    @if ($bills->isEmpty())<p class="card text-gray-600">{{ __($words === '' ? 'laundry_bills.none' : 'laundry_bills.none_search') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($bills as $bill)
                @php $due = $bill->stands() ? ($figures[(string) $bill->order_id]['due'] ?? 0) : 0; @endphp
                <li><a href="{{ route('panel.laundry_bills.show', $bill) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $bill->customerLabel() }}</span>@unless ($bill->stands()) <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs text-red-800">{{ __('laundry_bills.reversed') }}</span>@endunless
                        <span class="block text-sm text-gray-700">{{ __('laundry_bills.order', ['n' => $bill->order?->number()]) }}</span></span>
                    <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($bill->total_paisa) }}</span>@if ($due > 0)<span class="block text-xs text-rose-700">{{ __('laundry_bills.figures.due') }} {{ Money::show($due) }}</span>@endif<span class="block text-xs text-gray-600">{{ Display::digits($bill->number()) }}@if ($words !== '') · {{ Display::date($bill->day) }}@endif</span></span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $bills->links() }}</div>
    @endif
</x-layouts.panel>
