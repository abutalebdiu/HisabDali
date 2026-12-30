{{-- M81.16 One yearly contract as the admin sees it: nothing to press, no address and no number of the buyer. Needs $c. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServicePlans\Support\ContractWords; use App\Support\Display; $s = fn (string $key, array $fill = []) => __('service_contracts.show.'.$key, $fill); @endphp
<x-layouts.admin :title="$c->number">
    <a href="{{ route('admin.service_contracts.index') }}" class="btn-link !px-0 !text-indigo-700">← {{ __('service_contracts.admin.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3"><h1 class="text-xl font-semibold">{{ $c->planName() }}</h1><span class="font-mono text-sm text-gray-500">{{ $c->number }}</span>@include('service_plans::partials.state')</div>
    @if ($now = ContractWords::now($c, buyer: false))<p class="card mb-4 text-sm">{{ $now }}</p>@endif
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card"><dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[11rem_1fr]">
            <dt class="text-gray-500">{{ $s('provider') }}</dt><dd>@if ($c->provider && App\Support\Access\Access::allows('admin.service_provider.view'))<a href="{{ route('admin.service_providers.show', $c->provider) }}" class="text-indigo-700 hover:underline">{{ $c->provider_name }}</a>@else{{ $c->provider_name }}@endif</dd>
            <dt class="text-gray-500">{{ $s('buyer') }}</dt><dd>{{ $c->buyer_name }}</dd>
            <dt class="text-gray-500">{{ $s('service') }}</dt><dd>{{ $c->serviceLabel() }} × {{ Display::number($c->units_count) }}</dd>
            <dt class="text-gray-500">{{ $s('where') }}</dt><dd>{{ W::place($c->district, $c->upazila) }}</dd>
            @if ($c->ran())<dt class="text-gray-500">{{ $s('term') }}</dt><dd>{{ $s('term_dates', ['from' => Display::date($c->starts_on), 'to' => Display::date($c->ends_on)]) }}</dd>@endif
            <dt class="text-gray-500">{{ $s('price') }}</dt><dd>{{ Money::show($c->price_paisa) }}</dd><dt class="text-gray-500">{{ $s('paid') }}</dt><dd>{{ Money::show($c->paid()) }}</dd><dt class="text-gray-500">{{ $s('owed') }}</dt><dd>{{ Money::show($c->owed()) }}</dd>
        </dl><div class="mt-4 border-t border-gray-100 pt-4">@include('service_plans::partials.terms', ['terms' => (array) $c->terms])</div></section>
        <div class="space-y-4">
            @if ($c->visits->isNotEmpty())<section class="card"><h2 class="mb-1 font-semibold">{{ $s('visits') }}</h2>@include('service_plans::partials.visits', ['plain' => true])</section>@endif
            @if ($c->state === 'cancelled' && $c->ran())<section class="card"><h2 class="mb-2 font-semibold">{{ __('service_contracts.back.title') }}</h2>@include('service_plans::partials.back')</section>@endif
        </div>
    </div>
</x-layouts.admin>
