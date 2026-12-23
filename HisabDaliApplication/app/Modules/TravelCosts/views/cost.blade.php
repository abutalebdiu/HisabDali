{{-- M44.05 One cost: what of it came back or is lost, and taking it back. Needs what TravelCostController::cost gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $stands = $cost->stands(); $into = ($cost->party ? ['' => __('travel_costs.cost.supplier_account')] : []) + $accounts; $most = $sums['open'] > 0 ? $sums['open'] : $sums['lost']; @endphp
<x-layouts.panel :title="$cost->what">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travel_costs.show', $group) }}" class="btn-link !px-0">← {{ $group->name }}</a></p>
    @error('cost')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4">
        <h1 class="text-xl font-semibold">{{ $cost->what }}</h1>
        <p class="text-sm text-gray-600">{{ $cost->kindLabel() }} · {{ Display::date($cost->spent_on) }} · {{ $cost->party?->name ?? __('travel_costs.one.at_once') }}</p>
        <p @class(['mt-2 text-2xl font-semibold tabular-nums', 'text-gray-400 line-through' => ! $stands])>{{ Money::show($cost->total_paisa) }}</p>
        @if ($cost->people && $cost->each_paisa)<p class="text-sm text-gray-600">{{ __('travel_costs.one.people', ['n' => Display::number($cost->people), 'each' => Money::show($cost->each_paisa)]) }}</p>@endif
        @if (! $stands)<p class="mt-1 text-sm text-rose-700">{{ __('travel_costs.one.gone') }}</p>
        @elseif ($sums['back'] > 0 || $sums['lost'] > 0)<dl class="mt-3 grid grid-cols-3 gap-3 text-sm">@foreach (['open', 'back', 'lost'] as $key)<div><dt class="text-gray-600">{{ __('travel_costs.cost.'.$key) }}</dt><dd class="font-semibold">{{ Money::show($sums[$key]) }}</dd></div>@endforeach</dl>@endif
        @if ($cost->note)<p class="mt-3 text-sm text-gray-700">{{ $cost->note }}</p>@endif
        <p class="mt-3 text-xs text-gray-600">{{ __('travel_costs.cost.voucher') }} <a href="{{ route('panel.vouchers.show', $cost->voucher) }}" class="underline">{{ Display::digits((string) $cost->voucher->number) }}</a>@if ($cost->creator) · {{ __('travel_costs.cost.by', ['name' => $cost->creator->name]) }}@endif</p>
        @allowed('service.travel.cost.create')<p class="mt-3"><a href="{{ route('panel.travel_costs.create', ['again' => $cost->getKey()]) }}" class="btn-secondary">{{ __('travel_costs.cost.again') }}</a></p>@endallowed
    </section>

    @if ($cost->backs->isNotEmpty())
        <section id="backs" class="card mb-4"><h2 class="font-semibold">{{ __('travel_costs.cost.backs') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($cost->backs as $back)
                    <li class="py-2"><div class="flex justify-between gap-3"><span>{{ Display::date($back->day) }}@if ($back->reason) · {{ $back->reason }}@endif<span class="block text-xs text-gray-600">{{ Display::digits((string) $back->voucher->number) }}@unless ($back->stands()) · {{ __('travel_costs.one.gone') }}@endunless</span></span>
                        <span @class(['shrink-0 text-right', 'text-gray-400 line-through' => ! $back->stands()])>@if ($back->back_paisa > 0)<span class="block">{{ __('travel_costs.one.came_back', ['amount' => Money::show($back->back_paisa)]) }}</span>@endif @if ($back->lost_paisa > 0)<span class="block">{{ __('travel_costs.one.lost', ['amount' => Money::show($back->lost_paisa)]) }}</span>@endif</span></div>
                        @if ($back->stands() && Access::allows('service.travel.cost.manage'))
                            @if ($blocked)<p class="help">{{ $blocked }}</p>@else<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('travel_costs.cost.undo') }}</summary><form method="POST" action="{{ route('panel.travel_costs.undo', $back) }}" class="mt-2 max-w-md space-y-2">@csrf<x-form.text name="why" :id="'why_'.$back->getKey()" :label="__('travel_costs.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('travel_costs.cost.undo') }}</button></form></details>@endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($stands)
        @allowed('service.travel.cost.manage')
            @if ($most > 0)
                <section id="back" class="card mb-4"><h2 class="font-semibold">{{ __('travel_costs.cost.back_title') }}</h2><p class="help">{{ __($sums['open'] > 0 ? 'travel_costs.cost.back_help' : 'travel_costs.cost.from_lost') }}</p>
                    <form method="POST" action="{{ route('panel.travel_costs.back', $cost) }}" class="mt-3 max-w-xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $key }}">
                        <div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('travel_costs.fields.back')" />@if ($sums['open'] > 0)<x-form.number name="lost" :label="__('travel_costs.fields.lost')" />@endif</div>
                        <div><label for="account_id" class="label">{{ __('travel_costs.fields.into') }}</label><select id="account_id" name="account_id" class="input">@foreach ($into as $id => $name)<option value="{{ $id }}" @selected((string) old('account_id') === (string) $id)>{{ $name }}</option>@endforeach</select>@error('account_id')<p class="error">{{ $message }}</p>@enderror</div>
                        <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('travel_costs.fields.day')" :value="$today" required /><x-form.text name="reason" :label="__('travel_costs.fields.reason')" maxlength="200" /></div>
                        <button type="submit" class="btn-primary">{{ __('travel_costs.cost.save_back') }}</button></form>
                </section>
            @endif
            <section id="reverse" class="card"><h2 class="font-semibold">{{ __('travel_costs.cost.reverse') }}</h2><p class="help">{{ $blocked ?? __('travel_costs.cost.reverse_help') }}</p>
                @unless ($blocked)<form method="POST" action="{{ route('panel.travel_costs.reverse', $cost) }}" class="mt-2 max-w-md space-y-3">@csrf<x-form.text name="why" :label="__('travel_costs.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('travel_costs.cost.reverse') }}</button></form>@endunless
            </section>
        @endallowed
    @endif
</x-layouts.panel>
