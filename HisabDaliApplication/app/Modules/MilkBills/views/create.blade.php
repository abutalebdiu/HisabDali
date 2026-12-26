{{-- M58.05 Bills of some days: who, how much, one press. Needs $from, $to, $today, $rows (MilkBills::preview), $long, $customer, $formKey, $unasked, $choices. Added by hand (batch 36). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $l = fn ($v) => __('dairy_milk.litre', ['n' => Display::quantity($v)]); $day = fn ($d) => Display::date(CarbonImmutable::parse($d)); $refused = (array) session('refused', []); $can = array_filter($rows, fn ($r) => $r['bare'] <= 0 && $r['paisa'] > 0); $picked = is_array(old('customers')) ? old('customers') : null;
@endphp
<x-layouts.panel :title="__('milk_bills.make')">
    <a href="{{ route('panel.milk_bills.index') }}" class="btn-link !px-0">← {{ __('milk_bills.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('milk_bills.make') }}@if ($customer): {{ $customer->party->name }}@endif</h1>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('milk_bills.which_days') }}">@foreach ($choices as $key => [$a, $z])<a href="{{ route('panel.milk_bills.create', array_filter(['from' => $a, 'to' => $z, 'customer' => $customer?->getKey()])) }}" @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => [$a, $z] === [$from, $to], 'border-gray-200 bg-white text-gray-600' => [$a, $z] !== [$from, $to]])>{{ __('milk_bills.choices.'.$key) }}</a>@endforeach</nav>
    <form method="GET" action="{{ route('panel.milk_bills.create') }}" class="mb-4 flex max-w-3xl flex-wrap items-end gap-3">
        @if ($customer)<input type="hidden" name="customer" value="{{ $customer->getKey() }}">@endif
        <div><label for="q_from" class="label">{{ __('milk_bills.fields.from') }}</label><input id="q_from" type="date" name="from" value="{{ $from }}" max="{{ $today }}" class="input"></div>
        <div><label for="q_to" class="label">{{ __('milk_bills.fields.to') }}</label><input id="q_to" type="date" name="to" value="{{ $to }}" max="{{ $today }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('milk_bills.look') }}</button>
    </form>
    @if ($long)<p class="card max-w-3xl text-amber-900">{{ __('milk_customers.errors.bill_days', ['n' => Display::number(\App\Modules\MilkCustomers\Support\MilkSettings::get('bill_days'))]) }}</p>
    @elseif ($rows === [])<p class="card max-w-3xl text-gray-600">{{ __('milk_bills.nothing') }}</p>@endif
    @if ($refused !== [])<ul class="card mb-4 max-w-3xl space-y-1 text-sm text-red-700" role="alert">@foreach ($refused as $r)<li>{{ $r['name'] }}: {{ $r['why'] }}</li>@endforeach</ul>@endif
    @if ($unasked !== [])<div class="card mb-4 max-w-3xl text-sm text-amber-900"><p>{{ __('milk_bills.unasked') }}</p><p class="mt-1 flex flex-wrap gap-x-4">@foreach ($unasked as $u)<a class="btn-link !px-0" href="{{ route('panel.milk_rounds.index', $u) }}">{{ $day($u['day']) }}, {{ __('dairy_milk.times.'.$u['time']) }}</a>@endforeach</p></div>@endif
    @if ($rows !== [])
        <form method="POST" action="{{ route('panel.milk_bills.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $refused === [] ? old('form_key', $formKey) : $formKey }}"><input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="to" value="{{ $to }}">
            @foreach (['form_key', 'from', 'to', 'customers', 'form'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <ul class="card divide-y divide-gray-100 !py-0">
                @foreach ($rows as $id => $r)
                    @php $ok = isset($can[$id]); @endphp
                    <li class="py-3"><label class="flex items-start gap-3"><input type="checkbox" name="customers[]" value="{{ $id }}" class="mt-1 h-5 w-5" @disabled(! $ok) @checked($ok && ($picked === null || in_array($id, $picked, true)))>
                        <span class="min-w-0 flex-1"><span class="block font-semibold">{{ $r['customer']->party->name }}</span><span class="block text-sm text-gray-600">{{ $l($r['litres']) }} · {{ __('milk_bills.from_to', ['from' => $day($r['first']), 'to' => $day($r['last'])]) }}</span>
                            @if ($r['due'] !== 0)<span class="block text-sm text-gray-600">{{ __($r['due'] > 0 ? 'milk_bills.before' : 'milk_bills.ahead', ['sum' => Money::show(abs($r['due']))]) }}</span>@endif
                            @if ($r['bare'] > 0)<span class="block text-sm text-amber-800">{{ __('milk_bills.no_price', ['litre' => $l($r['bare'])]) }} <a class="underline" href="{{ route('panel.milk_customers.show', $id) }}">{{ __('milk_customers.prices.title') }}</a></span>@endif</span>
                        <strong class="text-right">{{ Money::show($r['paisa']) }}</strong></label>
                        @if ($ok)<input type="hidden" name="seen[{{ $id }}]" value="{{ $r['paisa'] }}">
                            <details class="ml-8 mt-1" @if (old('less.'.$id) || $errors->has('less.'.$id)) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('milk_bills.less') }}</summary><div class="mt-2 grid grid-cols-2 gap-2"><div><label class="label" for="less_{{ $id }}">{{ __('milk_bills.fields.less') }}</label><input id="less_{{ $id }}" name="less[{{ $id }}]" type="text" inputmode="decimal" autocomplete="off" maxlength="12" value="{{ is_scalar(old('less.'.$id)) ? old('less.'.$id) : '' }}" class="input">@error('less.'.$id)<p class="error">{{ $message }}</p>@enderror</div>
                                <div><label class="label" for="less_note_{{ $id }}">{{ __('milk_bills.fields.less_note') }}</label><input id="less_note_{{ $id }}" name="less_note[{{ $id }}]" type="text" maxlength="100" value="{{ is_scalar(old('less_note.'.$id)) ? old('less_note.'.$id) : '' }}" class="input">@error('less_note.'.$id)<p class="error">{{ $message }}</p>@enderror</div></div></details>@endif</li>
                @endforeach
            </ul>
            <p class="flex justify-between font-semibold"><span>{{ __('milk_bills.sum') }}</span><span>{{ Money::show(array_sum(array_column($can, 'paisa'))) }}</span></p>
            <p class="help">{{ __('milk_bills.help.make') }}</p>
            @if ($can !== [])<button type="submit" class="btn-primary w-full justify-center !py-3 text-lg">{{ __('milk_bills.make_these') }}</button>@endif
        </form>
    @endif
</x-layouts.panel>
