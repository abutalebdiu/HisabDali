{{--
    M82.05 The bill of an order (/panel/rest_bills/new/{order}): all of it, or
    with "split" some plates. "Work it out" writes nothing and comes back with
    the figures of the server; the same form prints the draft for the table.
    Works without javascript; the script only gives + and - at the plates.
    Needs $order, $split, $open, $look, $key, $made, $accounts, $cash,
    $parties. Added by hand (batch 46).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $fresh = $order->lines->filter(fn ($l) => $l->open() > 0);
    $more = filled(old('less_value')) || $errors->has('less_value');
@endphp
<x-layouts.panel :title="__('rest_bills.of', ['order' => $order->label()])">
    <p class="mb-2 text-sm">@allowed('service.restaurant.order.view')<a href="{{ route('panel.rest_orders.show', $order) }}" class="btn-link !px-0">← {{ $order->label() }}</a>@else<a href="{{ route('panel.rest_bills.index') }}" class="btn-link !px-0">← {{ __('rest_bills.title') }}</a>@endallowed</p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_bills.of', ['order' => $order->label()]) }}</h1>
    <p class="mb-4 text-sm text-gray-600">@if ($order->waiter){{ __('rest_bills.waiter') }}: {{ $order->waiter->name }}@endif @if ($order->guests) · {{ __('rest_bills.guests', ['n' => Display::number($order->guests)]) }}@endif</p>

    @if ($made->isNotEmpty())
        <section class="card mb-4 max-w-2xl text-sm">
            <h2 class="mb-1 font-semibold">{{ __('rest_bills.made_already') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($made as $one)<li class="flex justify-between gap-3 py-1"><a href="{{ route('panel.rest_bills.show', $one) }}" class="underline">{{ __('rest_bills.part', ['n' => Display::number($one->part)]) }} · {{ Display::digits($one->number()) }}</a><span>{{ Money::show((int) $one->voucher->total_paisa) }}</span></li>@endforeach</ul>
        </section>
    @endif

    @if ($open)
        <section class="card mb-4 max-w-2xl border-amber-300 bg-amber-50 text-sm" role="alert">
            <p>{{ __('rest_settings.open') }}</p>
            @allowed('service.restaurant.bill.manage')<p class="mt-2"><a href="{{ route('panel.rest_settings.edit') }}" class="btn-secondary">{{ __('rest_settings.title') }}</a></p>@endallowed
        </section>
    @endif

    @if ($fresh->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('rest_bills.errors.nothing') }}</p>
    @else
    <form method="POST" action="{{ route('panel.rest_bills.store', $order) }}" class="max-w-2xl space-y-4" novalidate data-rest-bill>
        @csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error">{{ $message }}</p>@enderror

        <section class="card">
            <div class="mb-2 flex items-baseline justify-between gap-3">
                <h2 class="font-semibold">{{ $split ? __('rest_bills.split_title') : __('rest_bills.food') }}</h2>
                @if ($split)<a href="{{ route('panel.rest_bills.create', $order) }}" class="btn-link !px-0 text-sm">{{ __('rest_bills.whole') }}</a>
                @elseif ($fresh->sum(fn ($l) => $l->open()) > 1)<a href="{{ route('panel.rest_bills.create', [$order, 'split' => 1]) }}" class="btn-link !px-0 text-sm">{{ __('rest_bills.split') }}</a>@endif
            </div>
            @if ($split)<input type="hidden" name="split" value="1"><p class="help mb-2">{{ __('rest_bills.split_help') }}</p>@endif
            @error('lines')<p class="error">{{ $message }}</p>@enderror
            <ul class="divide-y divide-gray-100">
                @foreach ($fresh as $line)
                    @php $id = (string) $line->getKey(); @endphp
                    <li class="flex items-center justify-between gap-3 py-2">
                        <span class="min-w-0"><span class="block font-medium">{{ $line->name }}</span><span class="text-sm text-gray-600">{{ Display::number($line->open()) }} × {{ Money::show($line->price_paisa) }}</span></span>
                        @if ($split)
                            <span class="flex shrink-0 items-center gap-1" data-plates data-most="{{ $line->open() }}">
                                <button type="button" class="btn-secondary !px-3 !py-2 text-lg" data-step="-1" aria-label="{{ __('rest_bills.minus', ['name' => $line->name]) }}" hidden>−</button>
                                <input type="text" inputmode="numeric" name="lines[{{ $id }}]" value="{{ is_scalar($typed = old('lines.'.$id, '')) ? $typed : '' }}" maxlength="4" class="input !w-16 text-center text-lg @error('lines.'.$id) input-error @enderror" aria-label="{{ __('rest_bills.plates_of', ['name' => $line->name]) }}" placeholder="{{ Display::number(0) }}">
                                <button type="button" class="btn-secondary !px-3 !py-2 text-lg" data-step="1" aria-label="{{ __('rest_bills.plus', ['name' => $line->name]) }}" hidden>+</button>
                            </span>
                        @else
                            <span class="shrink-0 font-medium">{{ Money::show($line->open() * $line->price_paisa) }}</span>
                        @endif
                    </li>
                    @error('lines.'.$id)<li><p class="error">{{ $message }}</p></li>@enderror
                @endforeach
            </ul>
            <details class="mt-3 border-t border-gray-100 pt-3" @if ($more) open @endif><summary class="cursor-pointer text-emerald-800">{{ __('rest_bills.give_less') }}</summary>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="less_value" :label="__('rest_bills.less')" /><x-form.select name="less_type" :label="__('rest_bills.less_type')" :options="__('rest_bills.less_types')" value="amount" /></div>
                <p class="help">{{ __('rest_bills.less_help') }}</p>
            </details>
        </section>

        @if ($look)
            <section class="card border-emerald-300 bg-emerald-50" role="status" data-look>
                @if ($split)<ul class="mb-2 text-sm">@foreach ($look['lines'] as $row)<li class="flex justify-between gap-3"><span>{{ $row['name'] }} × {{ Display::number($row['qty']) }}</span><span>{{ Money::show($row['amount']) }}</span></li>@endforeach</ul>@endif
                @include('rest_bills::partials.sums', ['sum' => $look])
                @if (($look['people'] ?? 0) > 1)
                    @php $each = \App\Modules\RestBills\Support\BillMath::equal($look['total'], $look['people']); @endphp
                    <p class="mt-2 border-t border-emerald-200 pt-2 text-sm font-medium">{{ __($each['each'] === $each['last'] ? 'rest_bills.equal_each' : 'rest_bills.equal_last', ['n' => Display::number($look['people']), 'each' => Money::show($each['each']), 'last' => Money::show($each['last'])]) }}</p>
                @endif
            </section>
        @endif

        <div class="flex flex-wrap items-end gap-2">
            <div class="w-28"><x-form.number name="people" :label="__('rest_bills.people')" :decimals="0" maxlength="3" /></div>
            <button type="submit" name="look" value="1" class="btn-secondary">{{ __('rest_bills.look') }}</button>
            <button type="submit" formaction="{{ route('panel.rest_bills.draft', $order) }}" formtarget="_blank" class="btn-secondary">{{ __('rest_bills.draft.print') }}</button>
        </div>
        <p class="help !mt-1">{{ __('rest_bills.people_help') }}</p>

        @include('rest_bills::partials.pay')

        <section class="card">
            <details @if ($order->party_id || filled(old('party_id')) || filled(old('customer_name')) || $errors->hasAny(['party_id', 'customer_name', 'customer_mobile', 'override_reason'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('rest_bills.on_account') }}</summary>
                <p class="help">{{ __('rest_bills.on_account_help') }}</p>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2"><x-form.select name="party_id" :label="__('rest_bills.customer')" :options="$parties" :value="$order->party_id" /></div>
                    <x-form.text name="customer_name" :label="__('rest_bills.customer_name')" maxlength="100" />
                    <x-form.mobile name="customer_mobile" :label="__('rest_bills.customer_mobile')" />
                    @if ($errors->has('override_reason') || filled(old('override_reason')))<div class="sm:col-span-2"><x-form.text name="override_reason" :label="__('parties.credit.override_reason')" maxlength="200" /></div>@endif
                </div>
            </details>
        </section>

        <button type="submit" class="btn-primary w-full !py-3 text-lg">{{ __('rest_bills.save') }}</button>
    </form>

    @if ($split)
    <script>
        (() => {
            const bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en');
            document.querySelectorAll('[data-plates]').forEach((box) => {
                const input = box.querySelector('input');
                box.querySelectorAll('[data-step]').forEach((b) => {
                    b.hidden = false;
                    b.addEventListener('click', () => {
                        const now = parseInt(input.value.replace(/[০-৯]/g, (d) => bangla.indexOf(d)), 10) || 0;
                        const next = String(Math.min(Number(box.dataset.most), Math.max(0, now + Number(b.dataset.step))));
                        input.value = en ? next : next.replace(/[0-9]/g, (d) => bangla[d]);
                    });
                });
            });
        })();
    </script>
    @endif
    @endif
</x-layouts.panel>
