{{-- M40.03 The account of one owner, and money given to him (/panel/bus_owners/{party}). Needs what BusOwnerController::show gives. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $date = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $q = ['from' => $book['from'], 'to' => $book['to']]; @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.bus_owners.index') }}" class="btn-link !px-0">← {{ __('bus_shares.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
    <p class="mb-3 text-sm">@include('city_bus::owners._owed', ['paisa' => $owed])</p>

    @if ($owed > 0)
        @allowed('transport.city_bus.share.pay')
        <section class="card mb-4 scroll-mt-4" id="pay" aria-labelledby="pay-title">
            <h2 id="pay-title" class="font-semibold">{{ __('bus_shares.pay_title') }}</h2><p class="help mb-2">{{ __('bus_shares.help.pay') }}</p>
            <form method="POST" action="{{ route('panel.bus_owners.pay', $party) }}" class="grid gap-3 sm:grid-cols-4" novalidate>
                @csrf<input type="hidden" name="form" value="pay"><input type="hidden" name="key" value="{{ old('form') === 'pay' ? old('key') : $key }}">
                @include('city_bus::partials.box', ['form' => 'pay', 'type' => 'number', 'name' => 'amount', 'label' => __('bus_shares.fields.amount'), 'value' => Money::toTaka($owed), 'needed' => true, 'help' => null])
                @include('city_bus::partials.box', ['form' => 'pay', 'type' => 'select', 'name' => 'account_id', 'label' => __('bus_shares.from_account'), 'options' => $accounts, 'empty' => false, 'value' => array_key_first($accounts), 'needed' => true, 'help' => null])
                @include('city_bus::partials.box', ['form' => 'pay', 'type' => 'date', 'name' => 'day', 'label' => __('city_bus.fields.day'), 'value' => $today, 'needed' => true, 'help' => null])
                @include('city_bus::partials.box', ['form' => 'pay', 'type' => 'text', 'name' => 'pay_note', 'label' => __('bus_shares.fields.pay_note'), 'value' => null, 'needed' => false, 'help' => null])
                <div class="sm:col-span-4"><button type="submit" class="btn-primary">{{ __('bus_shares.pay_now') }}</button></div>
            </form>
        </section>
        @endallowed
    @endif

    <section class="card mb-4" aria-labelledby="book-title">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <h2 id="book-title" class="font-semibold">{{ __('bus_shares.statement') }}</h2>
            <form method="GET" action="{{ route('panel.bus_owners.show', $party) }}" class="flex flex-wrap items-end gap-2"><input type="date" name="from" value="{{ $book['from'] }}" class="input !w-auto" aria-label="{{ __('bus_shares.fields.from') }}"><input type="date" name="to" value="{{ $book['to'] }}" class="input !w-auto" aria-label="{{ __('bus_shares.fields.to') }}"><button type="submit" class="btn-secondary">{{ __('city_bus.show_day') }}</button></form>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            <li class="flex justify-between gap-3 py-2 text-gray-600"><span>{{ $date($book['from']) }} · {{ __('bus_shares.opening') }}</span><span>{{ Money::signed($book['opening']) }}</span></li>
            @forelse ($book['rows'] as $r)
                <li class="flex items-start justify-between gap-3 py-2"><div class="min-w-0"><p>{{ $date($r['day']) }} · @if ($r['share_id'])<a href="{{ route('panel.bus_shares.show', $r['share_id']) }}" class="hover:underline">{{ $r['what'] }}</a>@else{{ $r['what'] }}@endif</p><p class="text-xs text-gray-500">{{ Display::digits($r['number']) }}</p></div>
                    <div class="shrink-0 text-right"><p class="font-medium">{{ $r['up'] ? '+ '.Money::show($r['up']) : '− '.Money::show($r['down']) }}</p><p class="text-xs text-gray-500">{{ __('bus_shares.cols.running') }} {{ Money::signed($r['running']) }}</p></div></li>
            @empty<li class="py-2 text-gray-600">{{ __('bus_shares.no_rows') }}</li>@endforelse
            <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ $date($book['to']) }} · {{ __('bus_shares.closing') }}</span><span>{{ Money::signed($book['closing']) }}</span></li>
        </ul>
        <div class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.bus_owners.show', [$party, 'print' => 'a4'] + $q) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('bus_shares.print') }}</a>@foreach ($formats as $f)<a href="{{ route('panel.bus_owners.show', [$party, 'export' => $f] + $q) }}" class="btn-secondary">{{ __('reports.export.'.$f) }}</a>@endforeach</div>
        <p class="help mt-2">{{ __('bus_shares.help.login') }}</p>
    </section>

    @if ($pays->isNotEmpty())
        <section class="card scroll-mt-4" id="pays" aria-labelledby="pays-title">
            <h2 id="pays-title" class="mb-2 font-semibold">{{ __('bus_shares.pays') }}</h2>
            @if ($errors->has('reason'))<p class="error" role="alert">{{ $errors->first('reason') }}</p>@endif
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($pays as $v)
                    <li class="py-2"><div class="flex justify-between gap-3"><span>{{ Display::date($v->voucher_date) }} · {{ Display::digits($v->number) }}@if ($v->notes) · {{ $v->notes }}@endif</span><span class="font-medium">{{ Money::show($v->total_paisa) }}</span></div>
                        @allowed('transport.city_bus.share.pay')@if (! $blocked)<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('bus_shares.take_back') }}</summary><form method="POST" action="{{ route('panel.bus_owners.pay.back', [$party, $v]) }}" class="mt-2 flex flex-wrap gap-2">@csrf<input type="text" name="reason" minlength="{{ $reason[0] }}" maxlength="{{ $reason[1] }}" required class="input sm:max-w-sm" placeholder="{{ __('city_bus.fields.reason') }}" aria-label="{{ __('city_bus.fields.reason') }}"><button type="submit" class="btn-danger">{{ __('bus_shares.take_back') }}</button></form></details>@endif @endallowed</li>
                @endforeach
            </ul>
            @if ($blocked)<p class="help mt-2">{{ $blocked }}</p>@endif
        </section>
    @endif
</x-layouts.panel>
