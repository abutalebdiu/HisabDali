{{-- M81.16 A yearly contract for the buyer: where it stands, the visits with a button to pick a day, money, terms, an early end, another term. Needs $c, $renew, $renewal. Added by hand (batch 48). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServicePlans\Support\ContractWords; use App\Support\Display;
    $s = fn (string $key, array $fill = []) => __('service_contracts.show.'.$key, $fill); $b = fn (string $key, array $fill = []) => __('service_contracts.back.'.$key, $fill);
    $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; $now = ContractWords::now($c, buyer: true); $left = $c->visits->where('kind', 'visit')->where('state', '!=', 'done')->count(); $last = $c->visits->pluck('booking')->filter()->last();
    $phone = $c->isActive() ? $c->business?->owner?->localMobile() : null; $calls = $c->calloutsLeft();
@endphp
<x-layouts.market :title="$c->planName()" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.service_contracts.index') }}" class="hover:text-teal-700">← {{ __('service_contracts.mine') }}</a></nav>
        <div class="mt-2 flex flex-wrap items-center gap-3"><h1 class="text-2xl font-bold text-gray-900">{{ $c->planName() }}</h1>@include('service_plans::partials.state')</div>
        <p class="mt-1 text-sm text-gray-600">{{ $c->provider_name }} · <span class="font-mono">{{ Display::digits($c->number) }}</span></p>
        @foreach (array_unique($errors->all()) as $message)<p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach
        @if ($now)<p class="mt-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $now }}@if ($c->ran() && $left > 0) {{ $s('not_done', ['n' => Display::number($left)]) }}@endif</p>@endif

        @if ($renewal)<p class="{{ $box }} text-sm"><a href="{{ route('account.service_contracts.show', $renewal->number) }}" class="font-medium text-teal-700 hover:underline">{{ $s('renewal', ['number' => Display::digits($renewal->number)]) }}</a></p>
        @elseif ($renew)<div class="{{ $box }} flex flex-wrap items-center justify-between gap-3"><p class="text-sm text-gray-700">{{ $s('renew_note') }}</p><a href="{{ route('account.service_contracts.renewal', $c->number) }}" class="inline-flex h-11 items-center rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ $s('renew') }}</a></div>@endif

        @if ($c->state === 'cancelled' && $c->ran())
            <section class="{{ $box }}"><h2 class="mb-3 font-semibold text-gray-900">{{ $b('title') }}</h2>
                @include('service_plans::partials.back')
                @if ($c->settled_at === null && $c->back_paisa !== null && $c->back_agreed_at === null && $c->back_paisa < $c->back_worked_paisa)
                    <form method="POST" action="{{ route('account.service_contracts.agree', $c->number) }}" class="mt-3">@csrf<input type="hidden" name="seen" value="{{ $c->back_paisa }}"><button type="submit" class="inline-flex h-11 items-center rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ $b('agree') }}</button></form>
                @endif
                @if ($c->settled_at === null)<p class="mt-3 text-sm text-gray-600">{{ $b('disagree') }}: <a href="{{ $last ? route('services.booking', $last->number) : route('site.contact') }}" class="font-medium text-teal-700 hover:underline">{{ $b('complain') }}</a></p>@endif
            </section>
        @endif

        @if ($c->ran())
            <section class="{{ $box }}"><h2 class="mb-1 font-semibold text-gray-900">{{ $s('visits') }}</h2>
                @include('service_plans::partials.visits')
                @if ($c->isActive() && $calls > 0)<div class="mt-3 border-t border-gray-100 pt-3 text-sm"><p class="text-gray-700">{{ $s('callouts_left', ['n' => Display::number($calls)]) }}</p><a href="{{ route('account.service_contracts.visit', $c->number) }}" class="mt-2 inline-flex h-11 items-center rounded-xl border border-teal-600 px-5 font-semibold text-teal-700 hover:bg-teal-50">{{ $s('callout') }}</a></div>@endif
                <p class="mt-3 text-xs text-gray-500">{{ $s('help') }}</p>
            </section>
            <section class="{{ $box }}"><h2 class="mb-2 font-semibold text-gray-900">{{ $s('money') }}</h2>
                @include('service_plans::partials.sums', ['receipt' => 'account.service_contracts.receipt'])
                <p class="mt-3 text-xs text-gray-500">{{ $s('pay_note') }}</p>
            </section>
        @endif

        <section class="{{ $box }}">
            <h2 class="mb-3 font-semibold text-gray-900">{{ __('service_contracts.terms.title') }}</h2>
            <dl class="mb-3 grid gap-x-6 gap-y-2 border-b border-gray-100 pb-3 text-sm sm:grid-cols-[11rem_1fr]">
                <dt class="text-gray-500">{{ $s('service') }}</dt><dd>{{ $c->serviceLabel() }}</dd>
                <dt class="text-gray-500">{{ $s('units') }}</dt><dd><ul class="list-disc pl-5">@foreach ($c->units as $unit)<li>{{ $unit->name }}</li>@endforeach</ul></dd>
                <dt class="text-gray-500">{{ $s('term') }}</dt><dd>@if ($c->ran()){{ $s('term_dates', ['from' => Display::date($c->starts_on), 'to' => Display::date($c->ends_on)]) }}@else{{ $s('wish') }}: {{ App\Modules\ServicePlans\Support\ContractVisits::month($c->wish_month) }}@endif</dd>
                <dt class="text-gray-500">{{ __('service_contracts.terms.price') }}</dt><dd class="font-medium">{{ App\Modules\Ledger\Support\Money::show($c->unit_paisa) }} × {{ Display::number($c->units_count) }} = {{ App\Modules\Ledger\Support\Money::show($c->price_paisa) }}</dd>
                <dt class="text-gray-500">{{ $s('where') }}</dt><dd class="break-words">{{ Display::digits($c->address) }}, {{ W::place($c->district, $c->upazila) }}</dd>
                @if ($phone)<dt class="text-gray-500">{{ $s('provider') }}</dt><dd><a href="tel:{{ $phone }}" class="font-medium text-teal-700 hover:underline">{{ Display::digits($phone) }}</a></dd>@endif
            </dl>
            @include('service_plans::partials.terms', ['terms' => (array) $c->terms])
            <div class="mt-4">@include('service_plans::partials.text')</div>
            <p class="mt-3 text-sm"><a href="{{ route('account.service_contracts.print', $c->number) }}" class="font-medium text-teal-700 hover:underline">{{ $s('print') }}</a></p>
        </section>

        @if ($c->state === 'asked')
            <form method="POST" action="{{ route('account.service_contracts.take_back', $c->number) }}" class="mt-5">@csrf<button type="submit" class="btn-danger h-12">{{ $s('take_back') }}</button></form>
        @elseif ($c->isActive())
            <details class="{{ $box }}"><summary class="cursor-pointer font-medium text-red-700">{{ $s('end') }}</summary><p class="mt-2 text-sm text-gray-600">{{ $s('end_note') }}</p>
                <form method="POST" action="{{ route('account.service_contracts.end', $c->number) }}" class="mt-3 max-w-lg space-y-3" novalidate>@csrf<x-form.text name="reason" :label="__('service_contracts.fields.reason')" required maxlength="200" /><button type="submit" class="btn-danger h-12">{{ $s('end_button') }}</button></form></details>
        @endif
    </div>
</x-layouts.market>
