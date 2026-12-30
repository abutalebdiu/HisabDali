{{-- M81.16 Yearly contracts beside single bookings, on the page of a service ($item) or of a provider ($provider). Draws nothing when there are none. Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServicePlans\Support\Plans; use App\Support\Display;
    $yearly = isset($item) ? Plans::forItem($item) : Plans::ofProvider($provider);
    $y = fn (string $key, array $fill = []) => __('service_contracts.'.$key, $fill);
@endphp
@if ($yearly->isNotEmpty())
    <section class="mt-8" aria-labelledby="yearly-title" id="yearly">
        <h2 id="yearly-title" class="text-xl font-bold text-gray-900">{{ $y('offers.title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ $y('offers.intro') }}</p>
        <ul class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach ($yearly as $plan)
                <li class="flex flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                    <p class="font-semibold text-gray-900">{{ $plan->name }}</p>
                    <p class="text-sm text-gray-600">{{ isset($item) ? $plan->provider->name : $plan->serviceLabel() }}@if (isset($item) && $plan->option) · {{ $plan->option->label() }}@endif</p>
                    <p class="mt-2 text-sm text-gray-700">{{ $y('terms.visits_n', ['n' => Display::number($plan->visits)]) }}, {{ $y('terms.months_n', ['n' => Display::number($plan->months)]) }}</p>
                    <p class="mt-1"><b class="text-lg text-gray-900">{{ Money::show($plan->price_paisa) }}</b> <span class="text-xs text-gray-500">{{ $y('offers.for_one') }}</span></p>
                    <p class="text-sm font-medium text-teal-800">{{ $y('terms.per_visit', ['sum' => Money::show($plan->perVisit())]) }}</p>
                    @if ($plan->tier_from)<p class="text-xs text-gray-600">{{ $y('terms.tier', ['n' => Display::number($plan->tier_from), 'sum' => Money::show($plan->tier_paisa)]) }}</p>@endif
                    <a href="{{ route('services.plan', $plan->getKey()) }}" class="mt-3 inline-flex h-10 items-center justify-center rounded-xl border border-teal-600 px-5 text-sm font-semibold text-teal-700 hover:bg-teal-50">{{ $y('offers.see') }}</a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
