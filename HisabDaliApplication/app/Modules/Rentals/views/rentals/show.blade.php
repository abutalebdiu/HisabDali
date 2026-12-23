{{--
    M39.01, M39.03 One rental (/panel/rentals/{id}): when, who and what, the
    handover (M39.02), its money with the next step open, the bill, costs and
    what is left of it. Needs $rental, $money (RentalMoney::of), $settings,
    $warnings, $vouchers, $accounts, $profit, $costs (null without the
    right), $headings, $today, $text, $blocked, $reason, $vat, $kinds.
    Added by hand (batch 24).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Rentals\Models\Rental; use App\Modules\Rentals\Support\RentalWords; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('transport.rental.booking.manage'); $mayTake = Access::allows('transport.rental.money.take'); $mayBack = Access::allows('transport.rental.deposit.return');
    $mayUndo = Access::allows('transport.rental.money.reverse');
    $is = fn (string ...$states) => in_array($rental->state, $states, true);
    $billed = $rental->isBilled(); $cancelled = $is(Rental::CANCELLED);
    $wrong = fn (string $form) => collect($errors->keys())->contains(fn (string $k) => str_starts_with($k, $form.'_'));
    $tel = $rental->party?->mobile;
@endphp
<x-layouts.panel :title="$rental->code()">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ RentalWords::vehicle($rental) }}</h1>
            <p class="flex flex-wrap items-center gap-2 text-sm text-gray-600">{{ Display::digits($rental->code()) }} @include('rentals::partials.state', ['rental' => $rental])</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($may && $is(Rental::PLANNED))<a href="{{ route('panel.rentals.edit', $rental) }}" class="btn-secondary">{{ __('rentals.edit') }}</a>@endif
            @if (! $cancelled)<a href="{{ route('panel.rentals.bill.print', $rental) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __($billed ? 'rentals.bill.print' : 'rentals.bill.print_draft') }}</a>@endif
            <a href="{{ route('panel.rentals.index') }}" class="btn-link self-center">{{ __('rentals.title') }}</a>
        </div>
    </div>
    @foreach (['rental', 'status'] as $field) @error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
    @include('rentals::partials.warnings', ['warnings' => $warnings])

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="space-y-4">
            <section class="card" aria-labelledby="facts-title">
                <h2 id="facts-title" class="mb-2 font-semibold">{{ __('rentals.parts.booking') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    <dt class="text-gray-600">{{ __('rentals.parts.customer') }}</dt><dd>{{ $rental->party?->name }}@if ($tel) · <a href="tel:{{ $tel }}" class="btn-link !px-0">{{ Display::digits(substr($tel, 3)) }}</a>@endif</dd>
                    <dt class="text-gray-600">{{ __('rentals.agreed_time') }}</dt><dd @class(['font-medium text-rose-700' => $rental->isLate()])>{{ RentalWords::span($rental->from_at, $rental->to_at) }}</dd>
                    @if ($rental->out_at)<dt class="text-gray-600">{{ __('rentals.real_time') }}</dt><dd>{{ $rental->back_at ? RentalWords::span($rental->out_at, $rental->back_at) : __('rentals.since', ['time' => RentalWords::time($rental->out_at)]) }}</dd>@endif
                    <dt class="text-gray-600">{{ __('rentals.parts.rent') }}</dt><dd>{{ Money::show($rental->rent_paisa) }}@if (in_array($rental->unit, ['hour', 'day'], true)) ({{ RentalWords::units($rental->unit, $rental->units) }} × {{ Money::show($rental->rate_paisa) }})@else ({{ RentalWords::units($rental->unit, $rental->units) }})@endif</dd>
                    @if ($rental->km_included !== null || $rental->extra_km_paisa)<dt class="text-gray-600">{{ __('rentals.km') }}</dt><dd>{{ $rental->km_included === null ? '' : __('rentals.km_in', ['km' => Display::number($rental->km_included)]) }}@if ($rental->extra_km_paisa) {{ __('rentals.km_more', ['amount' => Money::show($rental->extra_km_paisa)]) }}@endif</dd>@endif
                    @if ($rental->extra_hour_paisa)<dt class="text-gray-600">{{ __('rentals.fields.extra_hour') }}</dt><dd>{{ Money::show($rental->extra_hour_paisa) }}</dd>@endif
                    <dt class="text-gray-600">{{ __('rentals.parts.driver') }}</dt><dd>@if ($rental->with_driver){{ $rental->driver?->displayName() ?? __('rentals.with_driver') }}@else{{ __('rentals.self_drive') }}@if ($rental->papers_seen_at)<span class="block text-xs text-gray-600">{{ __('rentals.papers_were_seen', ['name' => $rental->papersSeer?->name ?? '—', 'time' => RentalWords::time($rental->papers_seen_at)]) }}</span>@elseif ($is(Rental::PLANNED, Rental::ACTIVE))<span class="block text-xs font-medium text-amber-800">{{ __('rentals.papers_not_seen') }}</span>@endif @endif</dd>
                    <dt class="text-gray-600">{{ __('rentals.fields.fuel_by') }}</dt><dd>{{ __('rentals.fuel.'.$rental->fuel_by) }}</dd>
                    @if ($rental->pickup)<dt class="text-gray-600">{{ __('rentals.fields.pickup') }}</dt><dd>{{ $rental->pickup }}</dd>@endif
                    @if ($rental->destination)<dt class="text-gray-600">{{ __('rentals.fields.destination') }}</dt><dd>{{ $rental->destination }}</dd>@endif
                    @if ($rental->note)<dt class="text-gray-600">{{ __('rentals.fields.note') }}</dt><dd class="whitespace-pre-line">{{ $rental->note }}</dd>@endif
                    @if ($cancelled)<dt class="text-gray-600">{{ __('rentals.boxes.reason') }}</dt><dd>{{ $rental->operation->close_reason }}</dd>@endif
                    <dt class="text-gray-600">{{ __('rentals.made_by') }}</dt><dd>{{ $rental->creator?->name ?? '—' }}, {{ RentalWords::time($rental->created_at) }}</dd>
                </dl>
            </section>

            @includeIf('rental_handovers::partials.panel', ['rental' => $rental])

            @if ($may && $is(Rental::ACTIVE))
                <details id="prolong" class="card" @if ($wrong('prolong')) open @endif>
                    <summary class="cursor-pointer font-semibold">{{ __('rentals.forms.prolong') }}</summary>
                    <p class="mt-1 text-sm text-gray-600">{{ __('rentals.prolong_help') }}</p>
                    <form method="POST" action="{{ route('panel.rentals.prolong', $rental) }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <x-form.text type="datetime-local" name="prolong_to_at" :label="__('rentals.boxes.to_at')" :value="RentalWords::box($rental->to_at->addDay())" required />
                        <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="prolong_rent" :label="__('rentals.boxes.rent')" /><x-form.number name="prolong_km" :label="__('rentals.fields.km_included')" :decimals="0" /></div>
                        @error('prolong_asset_id')<p class="error">{{ $message }}</p>@enderror @error('prolong_rental')<p class="error">{{ $message }}</p>@enderror
                        <button type="submit" class="btn-primary">{{ __('rentals.buttons.prolong') }}</button>
                    </form>
                </details>
            @endif
        </div>

        <div class="space-y-4">
            <section class="card" id="money" aria-labelledby="money-title">
                <h2 id="money-title" class="mb-2 font-semibold">{{ __('rentals.parts.money') }}</h2>
                <dl class="grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                    @if (! $cancelled)
                        <dt>{{ __('rentals.bill.rent') }}</dt><dd class="text-right">{{ Money::show($rental->rent_paisa) }}</dd>
                        @foreach ($rental->charges as $charge)<dt>{{ $kinds[$charge->kind] }}@if ($charge->label)<span class="text-gray-600">: {{ $charge->label }}</span>@endif</dt><dd class="text-right">{{ Money::signed($charge->signed()) }}</dd>@endforeach
                    @endif
                    <dt class="border-t border-gray-200 pt-1 font-semibold">{{ __($cancelled ? 'rentals.bill.kept' : ($billed ? 'rentals.bill.title' : 'rentals.expected')) }}</dt><dd class="border-t border-gray-200 pt-1 text-right font-semibold">{{ Money::show($money['bill']) }}</dd>
                    <dt>{{ __('rentals.paid') }}</dt><dd class="text-right">{{ Money::signed($money['paid']) }}</dd>
                    @if ($money['due'] >= 0)<dt class="font-semibold">{{ __('rentals.due') }}</dt><dd @class(['text-right font-semibold', 'text-rose-700' => $money['due'] > 0])>{{ Money::show($money['due']) }}</dd>
                    @else<dt class="font-semibold">{{ __('rentals.give_back') }}</dt><dd class="text-right font-semibold text-rose-700">{{ Money::show($money['due']) }}</dd>@endif
                    <dt>{{ __('rentals.deposit') }}</dt><dd class="text-right">{{ Money::show($money['deposit']) }}</dd>
                </dl>
                @if ($is(Rental::PLANNED) && ($rental->advance_asked_paisa > max(0, $money['paid']) || $rental->deposit_asked_paisa > $money['deposit']))
                    <p class="mt-2 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ __('rentals.asked', ['advance' => Money::show($rental->advance_asked_paisa), 'deposit' => Money::show($rental->deposit_asked_paisa)]) }}</p>
                @endif
                @if ($is(Rental::COMPLETED))<p class="mt-2 text-sm font-medium text-emerald-700">{{ __('rentals.all_settled') }}</p>@endif
                @if ($money['deposit'] > 0)<p class="mt-2 text-xs text-gray-600">{{ __('rentals.deposit_not_income') }}</p>@endif
            </section>

            @if ($may && ! $billed && $is(Rental::PLANNED, Rental::ACTIVE, Rental::RETURNED))
                @php $hand = $rental->charges->where('source', 'hand')->values(); @endphp
                <details id="charges" class="card" @if ($errors->has('charges') || $errors->has('rows') || $errors->has('rows.*')) open @endif>
                    <summary class="cursor-pointer font-semibold">{{ __('rentals.forms.charges') }}</summary>
                    <p class="mt-1 text-sm text-gray-600">{{ __('rentals.charges_help') }}</p>
                    @error('charges')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @foreach ($errors->get('rows.*') as $messages)<p class="error">{{ $messages[0] }}</p>@endforeach
                    <form method="POST" action="{{ route('panel.rentals.charges', $rental) }}" class="mt-3 space-y-2" novalidate>
                        @csrf
                        @for ($i = 0; $i < max(3, $hand->count() + 2, count((array) old('rows'))); $i++)
                            @php $row = $hand->get($i); @endphp
                            <div class="flex flex-wrap gap-2">
                                <select name="rows[{{ $i }}][kind]" class="input !w-36" aria-label="{{ __('rentals.boxes.kind') }}">@foreach ($kinds as $key => $name)<option value="{{ $key }}" @selected(old("rows.$i.kind", $row?->kind ?? 'other') === $key)>{{ $name }}</option>@endforeach</select>
                                <input type="text" name="rows[{{ $i }}][label]" value="{{ old("rows.$i.label", $row?->label) }}" class="input min-w-0 flex-1" maxlength="120" placeholder="{{ __('rentals.boxes.label') }}" aria-label="{{ __('rentals.boxes.label') }}">
                                <input type="text" name="rows[{{ $i }}][amount]" value="{{ old("rows.$i.amount", $row ? Display::number(RentalWords::short($row->amount_paisa)) : null) }}" class="input !w-28" inputmode="decimal" autocomplete="off" placeholder="৳" aria-label="{{ __('rentals.boxes.amount') }}">
                            </div>
                        @endfor
                        <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
                    </form>
                </details>
            @endif

            @if ($may && ! $billed && $is(Rental::RETURNED))
                <section id="bill" class="card border-emerald-300" aria-labelledby="bill-title">
                    <h2 id="bill-title" class="font-semibold">{{ __('rentals.forms.bill') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('rentals.bill_help') }}</p>
                    @if ($vat)<p class="mt-1 text-sm text-amber-800">{{ __('rentals.bill.no_vat') }}</p>@endif
                    <form method="POST" action="{{ route('panel.rentals.bill', $rental) }}" class="mt-3 space-y-3" novalidate>
                        @csrf <input type="hidden" name="bill_key" value="{{ old('bill_key', (string) Str::uuid()) }}">
                        <x-form.date name="bill_day" :label="__('rentals.boxes.day')" :value="$today" required />
                        @foreach (['bill_amount', 'bill_discount', 'bill_rental'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
                        <button type="submit" class="btn-primary w-full justify-center !py-3 !text-base">{{ __('rentals.buttons.bill', ['amount' => Money::show($money['bill'])]) }}</button>
                    </form>
                </section>
            @endif

            @if ($mayTake && $money['due'] > 0 && $is(Rental::PLANNED, Rental::ACTIVE, Rental::RETURNED))
                @php $ask = $billed || ! $is(Rental::PLANNED) ? $money['due'] : ($rental->advance_asked_paisa > max(0, $money['paid']) ? min($money['due'], $rental->advance_asked_paisa - max(0, $money['paid'])) : null); @endphp
                @include('rentals::partials.money_form', ['form' => 'receive', 'action' => 'panel.rentals.receive', 'amount' => $ask, 'help' => $billed ? null : __('rentals.receive_help'), 'open' => $billed])
            @endif
            @if ($mayTake && $is(Rental::PLANNED, Rental::ACTIVE))
                @include('rentals::partials.money_form', ['form' => 'deposit', 'action' => 'panel.rentals.deposit', 'amount' => $rental->deposit_asked_paisa > $money['deposit'] ? $rental->deposit_asked_paisa - $money['deposit'] : null, 'help' => __('rentals.deposit_help'), 'open' => false])
            @endif

            @if ($mayBack && $money['deposit'] > 0 && ($cancelled || $billed))
                @php $take = min($money['deposit'], max(0, $money['owed'])); @endphp
                <details id="back" class="card" open>
                    <summary class="cursor-pointer font-semibold">{{ __('rentals.forms.back') }}</summary>
                    <p class="mt-1 text-sm text-gray-600">{{ __('rentals.back_help') }}</p>
                    <form method="POST" action="{{ route('panel.rentals.deposit_back', $rental) }}" class="mt-3 space-y-3" novalidate>
                        @csrf <input type="hidden" name="back_key" value="{{ old('back_key', (string) Str::uuid()) }}">
                        <div class="grid gap-3 sm:grid-cols-2">
                            @if ($take > 0)<x-form.number name="back_taken" :label="__('rentals.boxes.taken')" :value="RentalWords::short($take)" />@endif
                            <x-form.number name="back_cash" :label="__('rentals.boxes.cash')" :value="RentalWords::short($money['deposit'] - $take)" />
                            <x-form.select name="back_account" :label="__('rentals.boxes.account_out')" :options="$accounts" :value="array_key_first($accounts)" />
                            <x-form.date name="back_day" :label="__('rentals.boxes.day')" :value="$today" required />
                            <x-form.text name="back_note" :label="__('rentals.boxes.note')" maxlength="120" />
                        </div>
                        @foreach (['back_rental', 'back_amount', 'back_key'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
                        <button type="submit" class="btn-primary">{{ __('rentals.buttons.back') }}</button>
                    </form>
                </details>
            @endif
            @if ($mayBack && $money['owed'] < 0 && ($cancelled || $billed))
                @include('rentals::partials.money_form', ['form' => 'refund', 'action' => 'panel.rentals.refund', 'amount' => -$money['owed'], 'help' => __('rentals.refund_help'), 'open' => true])
            @endif

            @if ($may && $is(Rental::PLANNED))
                <details id="cancel" class="card" @if ($wrong('cancel')) open @endif>
                    <summary class="cursor-pointer font-semibold text-rose-700">{{ __('rentals.forms.cancel') }}</summary>
                    <form method="POST" action="{{ route('panel.rentals.cancel', $rental) }}" class="mt-3 space-y-3" novalidate>
                        @csrf <input type="hidden" name="cancel_key" value="{{ old('cancel_key', (string) Str::uuid()) }}">
                        <x-form.text name="cancel_reason" :label="__('rentals.boxes.reason')" :help="__('rentals.reason_help', ['min' => Display::number($reason[0])])" maxlength="250" required />
                        @if ($money['paid'] > 0 || $money['deposit'] > 0)
                            <p class="text-sm">{{ __('rentals.cancel_help', ['paid' => Money::show(max(0, $money['paid'])), 'deposit' => Money::show($money['deposit'])]) }}</p>
                            @if ($money['paid'] > 0)<x-form.number name="cancel_keep" :label="__('rentals.boxes.keep')" value="0" :help="__('rentals.keep_help')" />@endif
                            @if ($mayBack)
                                <x-form.checkbox name="cancel_now" :label="__('rentals.boxes.now')" :checked="true" :help="__('rentals.now_help')" />
                                <x-form.select name="cancel_account" :label="__('rentals.boxes.account_out')" :options="$accounts" :value="array_key_first($accounts)" />
                            @else<p class="text-sm text-gray-600">{{ __('rentals.later_help') }}</p>@endif
                        @endif
                        <x-form.date name="cancel_day" :label="__('rentals.boxes.day')" :value="$today" required />
                        @foreach (['cancel_rental', 'cancel_amount', 'cancel_cash', 'cancel_status'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
                        <button type="submit" class="btn-danger">{{ __('rentals.buttons.cancel') }}</button>
                    </form>
                </details>
            @endif

            @if ($vouchers->isNotEmpty())
                <section id="vouchers" class="card" aria-labelledby="vouchers-title">
                    <h2 id="vouchers-title" class="font-semibold">{{ __('rentals.parts.vouchers') }}</h2>
                    @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @if ($mayUndo && $blocked)<p class="text-xs text-gray-600">{{ $blocked }}</p>@endif
                    <ul class="mt-1 divide-y divide-gray-100 text-sm">
                        @foreach ($vouchers as $voucher)
                            @php $cash = $voucher->lines->firstWhere('line_kind', 'payment'); $live = $voucher->isPosted(); @endphp
                            <li class="py-2">
                                <div class="flex items-start justify-between gap-3">
                                    <div @class(['min-w-0', 'text-gray-500 line-through' => ! $live])><a href="{{ route('panel.vouchers.show', $voucher) }}" class="hover:underline">{{ $cancelled && $voucher->voucher_type === 'rental_invoice' ? __('rentals.bill.kept') : __('vouchers.types.'.$voucher->voucher_type) }}</a><span class="block text-xs text-gray-600">{{ Display::date($voucher->voucher_date) }} · {{ Display::digits($voucher->number) }}@if ($cash?->account) · {{ $cash->account->label() }}@endif @if ($voucher->creator) · {{ $voucher->creator->name }}@endif</span></div>
                                    <div class="shrink-0 text-right"><span @class(['font-medium', 'text-gray-500 line-through' => ! $live])>{{ Money::show($voucher->total_paisa) }}</span>@if ($voucher->voucher_type === 'rental_deposit_back' && $voucher->total_paisa > $voucher->paid_paisa)<span class="block text-xs text-gray-600">{{ __('rentals.of_it_taken', ['amount' => Money::show($voucher->total_paisa - $voucher->paid_paisa)]) }}</span>@endif</div>
                                </div>
                                @if (! $live)<p class="text-xs text-gray-600">{{ __('rentals.reversed_why', ['reason' => $voucher->reversal_reason]) }}</p>
                                @elseif ($mayUndo && ! $blocked)
                                    <details class="mt-1"><summary class="cursor-pointer text-xs text-rose-700">{{ __('rentals.reverse') }}</summary>
                                        <form method="POST" action="{{ route('panel.rentals.reverse', [$rental, $voucher]) }}" class="mt-1 flex flex-wrap gap-2" novalidate>@csrf
                                            <input type="text" name="reason" class="input min-w-0 flex-1" maxlength="250" placeholder="{{ __('rentals.reason_help', ['min' => Display::number($reason[0])]) }}" aria-label="{{ __('rentals.boxes.reason') }}" required><button type="submit" class="btn-secondary">{{ __('rentals.reverse') }}</button></form></details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section class="card" aria-labelledby="profit-title">
            <h2 id="profit-title" class="mb-2 font-semibold">{{ __('rentals.parts.profit') }}</h2>
            <dl class="grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                <dt>{{ __('rentals.profit.income') }}</dt><dd class="text-right">{{ Money::signed($profit['income']) }}</dd>
                <dt>{{ __('rentals.profit.cost') }}</dt><dd class="text-right">{{ Money::signed($profit['cost']) }}</dd>
                <dt class="font-semibold">{{ __('rentals.profit.left') }}</dt><dd @class(['text-right font-semibold', 'text-rose-700' => $profit['left'] < 0])>{{ Money::signed($profit['left']) }}</dd>
            </dl>
            @if (! $billed && ! $cancelled)<p class="mt-1 text-xs text-gray-600">{{ __('rentals.profit.not_yet') }}</p>@endif
            @if ($costs !== null && $costs->isNotEmpty())
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @foreach ($costs as $cost)<li @class(['flex justify-between gap-3 py-1', 'text-gray-500 line-through' => ! $cost->isPosted()])><a href="{{ route('panel.expenses.show', $cost) }}" class="hover:underline">{{ $cost->lines->where('line_kind', 'account')->map(fn ($l) => $l->account?->label())->filter()->unique()->implode(', ') }} · {{ Display::date($cost->voucher_date) }}</a><span>{{ Money::show($cost->total_paisa) }}</span></li>@endforeach
                </ul>
            @endif
            @if ($headings !== [])
                <details id="cost" class="mt-3" @if ($wrong('cost')) open @endif>
                    <summary class="cursor-pointer font-medium">{{ __('rentals.forms.cost') }}</summary>
                    <form method="POST" action="{{ route('panel.rentals.cost', $rental) }}" class="mt-2 space-y-3" novalidate>
                        @csrf <input type="hidden" name="cost_key" value="{{ old('cost_key', (string) Str::uuid()) }}">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-form.select name="cost_heading" :label="__('rentals.boxes.heading')" :options="$headings" required />
                            <x-form.number name="cost_amount" :label="__('rentals.boxes.amount')" required />
                            <x-form.select name="cost_account" :label="__('rentals.boxes.account_out')" :options="$accounts" :value="array_key_first($accounts)" required />
                            <x-form.date name="cost_day" :label="__('rentals.boxes.day')" :value="$today" required />
                            <x-form.text name="cost_note" :label="__('rentals.boxes.note')" maxlength="120" />
                        </div>
                        <button type="submit" class="btn-primary">{{ __('rentals.buttons.cost') }}</button>
                    </form>
                </details>
            @endif
        </section>
        <section class="card" aria-labelledby="text-title">
            <h2 id="text-title" class="font-semibold">{{ __('rentals.parts.text') }}</h2>
            <p class="text-sm text-gray-600">{{ __('rentals.text_help') }}</p>
            <textarea readonly rows="8" class="input mt-2 text-sm" aria-labelledby="text-title">{{ $text }}</textarea>
            <a href="https://wa.me/{{ $tel ? ltrim($tel, '+') : '' }}?text={{ rawurlencode($text) }}" target="_blank" rel="noopener noreferrer" class="btn-secondary mt-2">{{ __('rentals.buttons.whatsapp') }}</a>
        </section>
    </div>
</x-layouts.panel>
