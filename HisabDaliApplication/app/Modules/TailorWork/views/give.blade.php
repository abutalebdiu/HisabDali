{{-- M62.03 Hand over all or some pieces, with the money. Needs $order, $money, $accounts, $cash, $key. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $ticked = old('_token') === null ? null : (array) old('pieces', []); @endphp
<x-layouts.panel :title="__('tailor_orders.show.give')">
    <a href="{{ route('panel.tailor_orders.show', $order) }}" class="btn-link !px-0">← {{ __('tailor_orders.one', ['n' => $order->number()]) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.show.give') }}: {{ $order->number() }} · {{ $order->name() }}</h1>
    <form method="POST" action="{{ route('panel.tailor_deliveries.store', $order) }}" class="card max-w-2xl" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <ul class="divide-y divide-gray-100">@foreach ($order->pieces->where('step', '!=', 'given') as $piece)
            @php $line = $order->lines->firstWhere('id', $piece->line_id); $here = $piece->step === 'done'; @endphp
            <li><label class="flex items-center gap-3 py-3"><input type="checkbox" name="pieces[]" value="{{ $piece->getKey() }}" @checked($here && ($ticked === null || in_array($piece->getKey(), $ticked, true))) @disabled(! $here) class="h-6 w-6 rounded border-gray-300 text-emerald-600"><span class="min-w-0 flex-1"><span class="font-semibold tabular-nums">{{ $piece->tagText() }}</span> {{ $line?->label() }}@unless ($here)<span class="text-sm text-gray-600"> · {{ __('tailor_work.at.'.$piece->step) }}</span>@endunless</span><span class="text-sm">{{ $piece->bill_id === null ? Money::show($line->price_paisa) : __('tailor_work.no_charge') }}</span></label></li>
        @endforeach</ul>@error('pieces')<p class="error">{{ $message }}</p>@enderror
        <p class="mt-3">{{ __('tailor_orders.figures.total') }}: {{ Money::show($money['total']) }} · {{ __('tailor_orders.figures.paid') }}: {{ Money::show($money['paid']) }}</p><p class="text-lg font-semibold">{{ __('tailor_orders.figures.due') }}: {{ Money::show($money['due']) }}</p>
        @if ($money['due'] > 0)<div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('tailor_orders.fields.paid')" :value="rtrim(rtrim(Money::toTaka($money['due']), '0'), '.')" /><x-form.select name="account_id" :label="__('tailor_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div><p class="help">{{ __('tailor_work.paid_help') }}</p>@endif
        @error('override_reason')<div class="mt-2"><x-form.text name="override_reason" :label="__('tailor_orders.fields.override_reason')" maxlength="200" /></div>@enderror
        <button type="submit" class="btn-primary mt-4 w-full !py-3 sm:w-auto">{{ __('tailor_work.give_save') }}</button>
    </form>
</x-layouts.panel>
