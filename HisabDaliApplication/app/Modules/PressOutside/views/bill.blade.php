{{-- M46.05 The bill of a supplier (/panel/press_outside/bills/create?party=…&work=…): the sums of the agreed prices stand there, for one paper or for all. Needs $party, $rows, $work, $accounts, $cash, $today, $key, $owed. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\PressRates\Support\PressWords; use App\Support\Display; $n = fn (int $x) => Display::quantity($x); @endphp
<x-layouts.panel :title="__('press_outside.bill.write')">
    <p class="mb-2 text-sm"><a href="{{ $work ? route('panel.press_outside.show', $work) : route('panel.press_outside.suppliers') }}" class="btn-link !px-0">← {{ $party->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_outside.bill.of', ['name' => $party->name]) }}</h1>@if ($owed > 0)<p class="text-sm text-gray-700">{{ __('press_outside.bill.owed_before', ['amount' => Money::show($owed)]) }}</p>@endif
    @if ($rows->isEmpty())<p class="card mt-3 max-w-2xl text-gray-600">{{ __('press_outside.bill.nothing') }}</p>
    @else
        <form method="POST" action="{{ route('panel.press_outside.bills.store') }}" class="card mt-3 max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="party_id" value="{{ $party->getKey() }}">
            @foreach (['form', 'rows', 'party_id'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
            <p class="text-sm text-gray-600">{{ __('press_outside.bill.help') }}</p>
            <ul class="divide-y divide-gray-100">@foreach ($rows as $r)
                @php $id = (string) $r->getKey(); $start = $work === null || (string) $r->work_id === $work ? $r->sum() : null; @endphp
                <li class="grid grid-cols-[1fr_auto] items-center gap-x-3 py-2.5"><label for="row_{{ $id }}" class="min-w-0"><span class="block break-words font-medium">{{ $r->what }}@if ($r->job), {{ $r->job->name }}@endif</span><span class="block text-sm text-gray-600">{{ $r->work->number() }} · {{ __('press_outside.went', ['n' => $n($r->sent)]) }}, {{ __('press_outside.good', ['n' => $n($r->good())]) }}@if ($r->spoilt() > 0), {{ __('press_outside.spoilt', ['n' => $n($r->spoilt())]) }}@endif</span>@if ($r->price_paisa !== null)<span class="block text-sm text-gray-600">{{ PressWords::rate($r->price_paisa, __('press_outside.bases.'.$r->basis)) }}</span>@endif</label>
                    <span class="flex items-center gap-1">৳<input type="text" id="row_{{ $id }}" name="rows[{{ $id }}]" value="{{ old('rows.'.$id, $start === null ? '' : Display::number(PressWords::box($start))) }}" inputmode="decimal" autocomplete="off" @class(['input !w-28 text-right text-lg', 'input-error' => $errors->has('rows.'.$id)])></span>@error('rows.'.$id)<p class="error col-span-2">{{ $message }}</p>@enderror</li>
            @endforeach</ul>
            <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="bill_no" :label="__('press_outside.fields.bill_no')" maxlength="40" /><x-form.date name="day" :label="__('press_outside.fields.bill_day')" :value="$today" :max="$today" required /></div>
            <fieldset><legend class="label">{{ __('press_outside.bill.pay_now') }}</legend>
                <label class="flex items-start gap-3 py-1"><input type="checkbox" name="pay_all" value="1" class="mt-1 h-5 w-5 rounded text-emerald-600" @checked(old('pay_all'))><span>{{ __('press_outside.fields.pay_all') }}</span></label>
                <div class="mt-1 grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('press_outside.fields.paid')" :help="__('press_outside.bill.paid_help')" /><x-form.select name="account_id" :label="__('press_outside.fields.account_id')" :options="$accounts" :value="$cash" /></div></fieldset>
            <x-form.text name="note" :label="__('press_outside.fields.note')" maxlength="200" />
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('press_outside.bill.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
