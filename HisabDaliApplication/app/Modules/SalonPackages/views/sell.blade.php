{{-- M42.03 Sell a package or a card (/panel/salon_packages/sell?plan=…&party=…). Needs $plans, $planId, $party, $parties, $card, $accounts, $cash, $key. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_packages.sell')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_packages.index') }}" class="btn-link !px-0">← {{ __('salon_packages.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __($card ? 'salon_packages.renew' : 'salon_packages.sell') }}</h1>
    @if ($plans->isEmpty())
        <p class="card text-gray-600">{{ __('salon_packages.no_offers') }} @allowed('service.salon.package.manage')<a href="{{ route('panel.salon_plans.index') }}" class="underline">{{ __('salon_packages.make_offer') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.salon_packages.sell.store') }}" class="max-w-2xl" novalidate>
            @csrf <input type="hidden" name="form_key" value="{{ $key }}">
            <fieldset class="card mb-4"><legend class="float-left mb-2 w-full font-semibold">{{ __('salon_packages.plan') }}</legend>
                <div class="clear-both grid gap-2">
                    @foreach ($plans as $plan)
                        <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-3 hover:bg-gray-50"><input type="radio" name="plan_id" value="{{ $plan->getKey() }}" @checked($planId === (string) $plan->getKey()) class="mt-1 size-4 text-emerald-600">
                            <span class="min-w-0 flex-1"><span class="font-medium">{{ $plan->label() }}</span><span class="block text-xs text-gray-600">{{ __($plan->isCard() ? 'salon_packages.card' : 'salon_packages.package') }} · {{ $plan->months === null ? __('salon_packages.no_end') : __('salon_packages.months', ['n' => Display::number($plan->months)]) }} · @include('salon_packages::partials.offer')</span></span>
                            <span class="shrink-0 font-semibold tabular-nums">{{ Money::show($plan->price_paisa) }}</span></label>
                    @endforeach
                </div>
                @error('plan_id')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <section class="card mb-4">
                <h2 class="mb-2 font-semibold">{{ __('salon_packages.customer') }}</h2>
                @if ($party)
                    <input type="hidden" name="party_id" value="{{ $party->getKey() }}"><p>{{ $party->name }} <a href="{{ route('panel.salon_packages.sell', array_filter(['plan' => $planId])) }}" class="ml-2 text-sm underline">{{ __('salon_bills.customer.change') }}</a></p>
                    @if ($card)<p class="text-sm text-gray-600">{{ __('salon_packages.cards.number') }} {{ Display::digits($card->number) }}, {{ __('salon_packages.cards.till', ['date' => Display::date($card->endsOn())]) }}</p>@endif
                    @error('party_id')<p class="error">{{ $message }}</p>@enderror
                @else
                    <x-form.select name="party_id" :label="__('salon_packages.customer')" :options="$parties" />
                    <details class="mt-3 text-sm" @if (filled(old('new_mobile')) || filled(old('new_name')) || $parties === []) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('salon_packages.customer_new') }}</summary>
                        <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="new_name" :label="__('salon_packages.new_name')" maxlength="100" /><x-form.mobile name="new_mobile" :label="__('salon_packages.new_mobile')" /></div>
                    </details>
                @endif
            </section>
            @include('salon_packages::partials.pay')
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
