{{-- M44.05 A group that does not travel after all, step by step (/panel/travel_costs/groups/{group}/cancel). Needs what GroupCancelController::show gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $t = fn (string $k, array $v = []) => __('travel_costs.cancel.'.$k, $v); $heldSum = $held->sum(fn ($b) => $money[(string) $b->getKey()]['held']); @endphp
<x-layouts.panel :title="$t('title').': '.$group->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travel_costs.show', $group) }}" class="btn-link !px-0">← {{ $group->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}: {{ $group->name }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $group->daysText() }} · {{ $group->stateLabel() }}</p>
    @error('cost')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
    @if ($left)
        <p class="card">{{ $t('left') }}</p>
    @else
        <p class="mb-4 max-w-3xl text-sm">{{ $done ? $t('group_done') : $t('intro') }} {{ $t('not_told') }}</p>

        <section id="bookings" class="card mb-4"><h2 class="font-semibold">{{ $t('step_bookings') }}</h2>
            @error('step_bookings')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if ($open->isEmpty())<p class="mt-1 text-sm text-emerald-800">✓ {{ $t('bookings_done') }}</p>
            @else
                <ul class="my-2 divide-y divide-gray-100 text-sm">
                    @foreach ($open as $booking)
                        @php $paid = $money[(string) $booking->getKey()]['held']; @endphp
                        <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="font-medium">{{ $booking->party?->name }}</span><span class="block text-xs text-gray-600">{{ Display::digits($booking->number()) }} · {{ $t('people', ['n' => Display::number($booking->lines_count)]) }} · {{ $booking->stateLabel() }}</span></span>
                            <span class="shrink-0 text-right"><span class="block">{{ $paid > 0 ? $t('paid', ['amount' => Money::show($paid)]) : $t('nothing_paid') }}</span>@if ($call && $booking->party?->mobile)<a href="tel:{{ $booking->party->mobile }}" class="btn-secondary mt-1 !px-3 !py-1">{{ $t('call') }}</a>@endif</span></li>
                    @endforeach
                </ul>
                <p class="help">{{ $t('bookings_help') }}</p>
                @if (Access::allows('service.travel.booking.cancel'))
                    <form method="POST" action="{{ route('panel.travel_costs.cancel.bookings', $group) }}" class="mt-2 max-w-md space-y-3">@csrf<x-form.text name="why" id="why_bookings" :label="__('travel_costs.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ $t('bookings_press') }} ({{ Display::number($open->count()) }})</button></form>
                @else<p class="help">{{ $t('no_right') }}</p>@endif
            @endif
        </section>

        <section id="money" class="card mb-4"><h2 class="font-semibold">{{ $t('step_money') }}</h2>
            @foreach (['step_money', 'give', 'held', 'account_id'] as $field) @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($held->isEmpty())<p class="mt-1 text-sm text-gray-700">{{ $t('money_done') }}</p>
            @else
                <p class="text-sm">{{ $t('money_sum') }}: <span class="font-semibold">{{ Money::show($heldSum) }}</span></p><p class="help">{{ $t('money_help') }}</p>
                @php $give = Access::allows('service.travel.money.manage'); @endphp
                <form method="POST" action="{{ route('panel.travel_costs.cancel.money', $group) }}" class="mt-2 space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $key }}">
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($held as $booking)
                            @php $id = (string) $booking->getKey(); @endphp
                            <li class="flex items-start gap-3 py-2">@if ($give)<input type="checkbox" id="give_{{ $id }}" name="give[]" value="{{ $id }}" class="mt-1 size-5"><input type="hidden" name="held[{{ $id }}]" value="{{ $money[$id]['held'] }}">@endif
                                <span class="min-w-0 flex-1"><label for="give_{{ $id }}" class="font-medium">{{ $booking->party?->name }}</label><span class="block text-xs text-gray-600">{{ Display::digits($booking->number()) }}@allowed('service.travel.booking.view') · <a href="{{ route('panel.travel_bookings.show', $booking) }}" class="underline">{{ $t('one') }}</a>@endallowed</span></span>
                                <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($money[$id]['held']) }}</span>@if ($call && $booking->party?->mobile)<a href="tel:{{ $booking->party->mobile }}" class="btn-secondary mt-1 !px-3 !py-1">{{ $t('call') }}</a>@endif</span></li>
                        @endforeach
                    </ul>
                    @if ($give)
                        <div class="grid max-w-xl gap-3 sm:grid-cols-2"><x-form.select name="account_id" id="money_account" :label="__('travel_costs.fields.account_id')" :options="$accounts" :value="array_key_first($accounts)" required /><x-form.date name="day" id="money_day" :label="__('travel_costs.fields.day')" :value="$today" required /></div>
                        <button type="submit" class="btn-primary">{{ $t('money_press') }}</button>
                    @else<p class="help">{{ $t('no_right') }}</p>@endif
                </form>
            @endif
        </section>

        <section id="costs" class="card mb-4"><h2 class="font-semibold">{{ $t('step_costs') }}</h2>
            @foreach (['back', 'lost', 'into'] as $field) @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($costs->isEmpty())<p class="mt-1 text-sm text-emerald-800">✓ {{ $t('costs_done') }}</p>
            @else
                <p class="text-sm">{{ $t('open_sum') }}: <span class="font-semibold">{{ Money::show($ahead) }}</span></p><p class="help">{{ $t('costs_help') }}</p>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($costs as $cost)
                        <li class="py-3"><div class="flex justify-between gap-3 text-sm"><span><a href="{{ route('panel.travel_costs.cost', $cost) }}" class="font-medium underline">{{ $cost->what }}</a><span class="block text-xs text-gray-600">{{ $cost->kindLabel() }} · {{ $cost->party?->name ?? __('travel_costs.one.at_once') }}</span></span><span class="shrink-0 font-semibold tabular-nums">{{ Money::show($cost->sums()['open']) }}</span></div>
                            <form method="POST" action="{{ route('panel.travel_costs.back', $cost) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf <input type="hidden" name="form_key" value="{{ \Ramsey\Uuid\Uuid::uuid5($key, (string) $cost->getKey()) }}"><input type="hidden" name="from" value="cancel"><input type="hidden" name="rest_lost" value="1"><input type="hidden" name="day" value="{{ $today }}">
                                <div class="w-32"><label class="label" for="back_{{ $cost->getKey() }}">{{ __('travel_costs.fields.back') }}</label><input type="text" id="back_{{ $cost->getKey() }}" name="back" value="{{ Display::number(0) }}" inputmode="decimal" autocomplete="off" class="input"></div>
                                <div class="min-w-0 flex-1"><label class="label" for="into_{{ $cost->getKey() }}">{{ __('travel_costs.fields.into') }}</label><select id="into_{{ $cost->getKey() }}" name="account_id" class="input">@if ($cost->party)<option value="">{{ __('travel_costs.cost.supplier_account') }}</option>@endif @foreach ($accounts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
                                <button type="submit" class="btn-primary">{{ $t('costs_press') }}</button></form></li>
                    @endforeach
                </ul>
            @endif
            @if ($lost > 0)<p class="mt-2 text-sm">{{ $t('lost') }}: <span class="font-semibold text-rose-700">{{ Money::show($lost) }}</span></p>@endif
        </section>

        <section id="group" class="card"><h2 class="font-semibold">{{ $t('step_group') }}</h2>
            @error('step_group')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if ($done)<p class="mt-1 text-sm text-emerald-800">✓ {{ $t('group_done') }}</p>
            @else<p class="help">{{ $t('group_help') }}</p>
                @if (! $ready)<p class="mt-1 text-sm text-amber-800">{{ $t('group_wait') }}</p>
                @elseif (Access::allows('service.travel.package.manage'))<form method="POST" action="{{ route('panel.travel_costs.cancel.group', $group) }}" class="mt-2 max-w-md space-y-3">@csrf<x-form.text name="why" id="why_group" :label="__('travel_costs.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ $t('group_press') }}</button></form>
                @else<p class="help">{{ $t('no_right') }}</p>@endif
            @endif
        </section>
    @endif
</x-layouts.panel>
