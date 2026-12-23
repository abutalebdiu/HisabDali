{{--
    M42.06 The customers of a salon (/panel/salon_customers): search, "not
    seen for", sort. Needs $customers (parties with visits, last_day, paisa),
    $search, $away, $sort, $money, $today. Added by hand (batch 26).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SalonCustomers\Support\CustomerList; use App\Modules\SalonCustomers\Support\CustomerSettings; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $ago = function (?string $day) use ($today) {
        if ($day === null) { return __('salon_customers.never'); }
        $days = (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse($today));
        return __('salon_customers.last_seen', ['day' => Display::date(CarbonImmutable::parse($day))]).' ('.($days < 1 ? __('salon_customers.today') : __('salon_customers.days_ago', ['n' => Display::number($days)])).')';
    };
    $keep = fn (array $change) => route('panel.salon_customers.index', array_filter(array_replace(['q' => $search, 'away' => $away, 'sort' => $sort === 'last' ? null : $sort], $change)));
    $choices = (array) CustomerSettings::get('away_days');
    $sorts = array_diff(CustomerList::SORTS, $money ? [] : ['paisa']);
@endphp
<x-layouts.panel :title="__('salon_customers.title')">
    <div class="mb-1 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_customers.title') }}</h1>
        @if (Route::has('panel.salon_reminders.index') && Access::allowsAny(\App\Modules\SalonReminders\Controllers\SalonReminderController::LIST_KEYS))<a href="{{ route('panel.salon_reminders.index') }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-4 w-4']) {{ __('salon_reminders.title') }}</a>@endif
    </div>
    <p class="mb-3 text-sm text-gray-600">{{ __('salon_customers.intro') }}</p>

    <form method="GET" action="{{ route('panel.salon_customers.index') }}" class="mb-3 flex flex-wrap items-end gap-2" role="search">
        @if ($away)<input type="hidden" name="away" value="{{ $away }}">@endif
        <input type="search" name="q" value="{{ $search }}" maxlength="60" placeholder="{{ __('salon_customers.search') }}" aria-label="{{ __('salon_customers.search') }}" class="input min-w-0 flex-1 basis-56">
        <select name="sort" class="input w-auto" aria-label="{{ __('salon_customers.sort') }}">@foreach ($sorts as $key)<option value="{{ $key }}" @selected($sort === $key)>{{ __('salon_customers.sorts.'.$key) }}</option>@endforeach</select>
        <button type="submit" class="btn-primary">{{ __('ui.search') }}</button>
    </form>
    <nav class="mb-4 flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('salon_customers.away') }}">
        <span class="text-gray-600">{{ __('salon_customers.away') }}:</span>
        @foreach ([null, ...$choices] as $days)
            <a href="{{ $keep(['away' => $days]) }}" @if ($away === $days) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $away === $days, 'border-gray-200 bg-white text-gray-700' => $away !== $days])>{{ $days === null ? __('salon_customers.away_all') : __('salon_customers.away_days', ['n' => Display::number($days)]) }}</a>
        @endforeach
    </nav>

    @if ($customers->isEmpty())
        <div class="card py-8 text-center text-gray-600"><p>{{ $search === '' && $away === null ? __('salon_customers.none_yet') : __('ui.no_match') }}</p>
            @if ($search !== '' || $away !== null)<a href="{{ route('panel.salon_customers.index') }}" class="btn-link mt-2 inline-block">{{ __('ui.clear') }}</a>@endif</div>
    @else
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($customers as $customer)
                <li class="min-w-0">
                    <a href="{{ route('panel.salon_customers.show', $customer) }}" class="card block !p-4 transition hover:border-emerald-300">
                        <span class="flex items-start justify-between gap-2"><span class="truncate font-medium">{{ $customer->name }}</span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $customer->mobile ? Display::digits('•••'.$customer->mobileLast4()) : __('salon_customers.no_mobile') }}</span></span>
                        <span class="mt-1 block text-sm text-gray-700">{{ $ago($customer->last_day) }}</span>
                        @if ($customer->visits)<span class="block text-xs text-gray-500">{{ __('salon_customers.visits_count', ['n' => Display::number($customer->visits)]) }}@if ($money) · {{ __('salon_customers.spent', ['sum' => Money::show((int) $customer->paisa)]) }}@endif</span>@endif
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $customers->links() }}</div>
    @endif
</x-layouts.panel>
