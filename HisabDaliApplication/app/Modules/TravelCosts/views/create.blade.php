{{-- M44.05 One cost of a group (/panel/travel_costs/create?group=…). Needs what TravelCostController::create gives. Added by hand (batch 28). --}}
@php use App\Modules\TravelBookings\Support\BookingWords; use App\Modules\TravelCosts\Models\TravelCost; use App\Modules\TravelCosts\Support\Costs; $sum = fn (?int $n) => $n ? BookingWords::short($n) : null; @endphp
<x-layouts.panel :title="__('travel_costs.new')">
    <p class="mb-2 text-sm"><a href="{{ $group ? route('panel.travel_costs.show', $group) : route('panel.travel_costs.index') }}" class="btn-link !px-0">← {{ $group?->name ?? __('travel_costs.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_costs.new') }}</h1>
    @if ($groups === [])
        <p class="card text-gray-600">{{ __('travel_costs.none') }}</p>
    @else
        @error('cost')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('panel.travel_costs.store') }}" class="max-w-3xl space-y-4" novalidate>
            @csrf <input type="hidden" name="form_key" value="{{ $key }}">
            <section class="card space-y-3">
                <x-form.select name="group_id" :label="__('travel_costs.fields.group_id')" :options="$groups" :value="$group?->getKey()" required />
                @if ($group && Costs::left($group))<p class="help">{{ __('travel_costs.form.late') }}</p>@elseif ($group?->state === 'cancelled')<p class="help">{{ __('travel_costs.form.cancelled') }}</p>@endif
                <fieldset><legend class="label">{{ __('travel_costs.fields.kind') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-3">@foreach (TravelCost::KINDS as $kind)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-3"><input type="radio" name="kind" value="{{ $kind }}" @checked(old('kind', $again?->kind) === $kind) class="size-5 text-emerald-600">{{ __('travel_costs.kinds.'.$kind) }}</label>@endforeach</div>
                    @error('kind')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <x-form.text name="what" :label="__('travel_costs.fields.what')" :value="$again?->what" maxlength="150" required />
                <p class="help">{{ __('travel_costs.air_rule') }}</p>
            </section>
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('travel_costs.form.how_much') }}</h2><p class="help">{{ __('travel_costs.form.how_much_help') }}</p>
                <div class="grid grid-cols-2 gap-3"><x-form.number name="people" :decimals="0" :label="__('travel_costs.fields.people')" :value="$again?->people" /><x-form.number name="each" :label="__('travel_costs.fields.each')" :value="$sum($again?->each_paisa)" /></div>
                <x-form.number name="total" :label="__('travel_costs.fields.total')" :value="$again && ! $again->each_paisa ? $sum($again->total_paisa) : null" />
            </section>
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('travel_costs.form.who') }}</h2>
                <x-form.select name="party_id" :label="__('travel_costs.fields.party_id')" :options="$suppliers" :value="$again?->party_id" :help="__('travel_costs.form.supplier_help')" />
                <details class="text-sm" @if (filled(old('supplier_name')) || $errors->has('supplier_mobile') || $suppliers === []) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('travel_costs.form.supplier_new') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="supplier_name" :label="__('travel_costs.fields.supplier_name')" maxlength="100" /><x-form.mobile name="supplier_mobile" :label="__('travel_costs.fields.supplier_mobile')" /></div></details>
                <div><x-form.checkbox name="pay_all" :label="__('travel_costs.form.pay_all')" /></div>
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('travel_costs.form.paid')" :help="__('travel_costs.form.paid_help')" /><x-form.select name="account_id" :label="__('travel_costs.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" /></div>
            </section>
            <section class="card grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('travel_costs.fields.day')" :value="$today" required /><x-form.text name="note" :label="__('travel_costs.fields.note')" maxlength="300" /></section>
            <p class="help">{{ __('travel_costs.form.penalty') }}</p>
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('travel_costs.form.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
