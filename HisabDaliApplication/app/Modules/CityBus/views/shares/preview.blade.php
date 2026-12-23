{{-- M40.03 What a sharing would come to, every line of it, before anything is written (/panel/bus_shares/bus/{asset}). Needs $asset, $from, $to, $work (or null) and $refused, $today, $voucherDay, $key, $shares. Added by hand (batch 26). --}}
@php use App\Modules\CityBus\Support\Owners; use App\Modules\CityBus\Support\Sharing; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('bus_shares.share_now')">
    <a href="{{ route('panel.bus_owners.index') }}" class="btn-link !px-0">← {{ __('bus_shares.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('bus_shares.preview', ['bus' => Vehicles::label($asset)]) }}</h1>
    @if ($errors->any())<p class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $errors->first() }}</p>@endif

    <form method="GET" action="{{ route('panel.bus_shares.preview', $asset) }}" class="card mb-4">
        <div class="flex flex-wrap items-end gap-3">
            <div><label for="s-from" class="label">{{ __('bus_shares.fields.from') }}</label><input type="date" id="s-from" name="from" value="{{ $from }}" max="{{ $today }}" class="input"></div>
            <div><label for="s-to" class="label">{{ __('bus_shares.fields.to') }}</label><input type="date" id="s-to" name="to" value="{{ $to }}" max="{{ $today }}" class="input"></div>
            <button type="submit" class="btn-secondary">{{ __('bus_shares.work') }}</button>
        </div>
        @if ($refused)<p class="error mt-2" role="alert">{{ $refused }}</p>@endif
        @if ($work)
            <p class="help mt-2">{{ __('bus_shares.help.preview') }}</p>
            @if ($work['lines'] === [])<p class="mt-2 text-sm text-gray-600">{{ __('bus_shares.nothing') }}</p>
            @else
                <input type="hidden" name="chosen" value="1">
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @foreach ($work['lines'] as $line)
                        <li @class(['flex items-start justify-between gap-3 py-2', 'text-gray-400' => ! $line['counts']])>
                            @if ($line['choice'])<label class="flex items-start gap-2"><input type="checkbox" @if ($line['side'] === 'income') name="other[]" value="{{ $line['key'] }}" @else name="wear" value="1" @endif class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($line['counts'])><span>{{ $line['name'] }}<span class="help block">{{ __($line['side'] === 'income' ? 'bus_shares.help.other' : 'bus_shares.help.wear') }}</span></span></label>
                            @else<span>{{ $line['name'] }}</span>@endif
                            <span class="shrink-0">{{ Money::signed($line['side'] === 'income' ? $line['paisa'] : -$line['paisa']) }}</span>
                        </li>
                    @endforeach
                </ul>
                @if (collect($work['lines'])->contains('choice', true))<button type="submit" class="btn-secondary mt-2">{{ __('bus_shares.work') }}</button>@endif
            @endif
        @endif
    </form>

    @if ($work)
        @if ($work['gap'])<p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('bus_shares.help.gap', ['from' => Display::date(CarbonImmutable::parse($work['gap'][0])), 'to' => Display::date(CarbonImmutable::parse($work['gap'][1]))]) }}</p>@endif
        <section class="card mb-4">
            @include('city_bus::shares._sums', ['s' => $work])
            @if ($work['result'] < 0)<p class="mt-2 text-sm text-amber-900">{{ __('bus_shares.help.loss') }}</p>
            @else<h2 class="mb-1 mt-4 font-semibold">{{ __('bus_shares.who_gets') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($work['parts'] as $p)<li class="flex justify-between gap-3 py-2"><span>{{ $p['name'] }} <span class="text-gray-500">({{ Owners::percent($p['bp']) }})</span></span><span class="font-medium">{{ Money::show($p['paisa']) }}</span></li>@endforeach</ul>@endif
            <p class="help mt-2">{{ __('bus_shares.help.method') }}</p>
        </section>
        @if ($work['open'] !== [])<p class="card mb-4 text-sm text-amber-900">{{ __('bus_shares.help.open', ['days' => Sharing::dates($work['open'])]) }}</p>
        @elseif ($work['lines'] !== [] || $work['late'] !== 0)
            @allowed('transport.city_bus.share.manage')
            <form method="POST" action="{{ route('panel.bus_shares.store', $asset) }}" class="card mb-4 flex flex-wrap items-end gap-3" novalidate>
                @csrf<input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="from" value="{{ $work['from'] }}"><input type="hidden" name="to" value="{{ $work['to'] }}"><input type="hidden" name="seen" value="{{ $work['result'] }}"><input type="hidden" name="wear" value="{{ $work['wear'] ? 1 : 0 }}">
                @foreach ($work['other'] as $o)<input type="hidden" name="other[]" value="{{ $o }}">@endforeach
                <div><label for="s-day" class="label">{{ __('bus_shares.voucher_day') }}</label><input type="date" id="s-day" name="day" value="{{ $voucherDay }}" min="{{ $work['to'] }}" max="{{ $today }}" class="input"><p class="help">{{ __('bus_shares.help.day') }}</p></div>
                <button type="submit" class="btn-primary">{{ __($work['result'] < 0 ? 'bus_shares.confirm_loss' : 'bus_shares.confirm') }}</button>
            </form>
            @endallowed
        @endif
    @endif

    <section aria-labelledby="history-title">
        <h2 id="history-title" class="mb-2 font-semibold">{{ __('bus_shares.history') }}</h2>
        @if ($shares->isEmpty())<p class="card text-sm text-gray-600">{{ __('bus_shares.no_history') }}</p>
        @else<ul class="card divide-y divide-gray-100 !py-1 text-sm">@foreach ($shares as $s)<li><a href="{{ route('panel.bus_shares.show', $s) }}" @class(['flex justify-between gap-3 py-2.5 hover:underline', 'text-gray-400 line-through' => ! $s->stands()])><span>{{ Display::date($s->from_on) }} – {{ Display::date($s->to_on) }}</span><span class="font-medium">{{ Money::signed($s->result_paisa) }}</span></a></li>@endforeach</ul>@endif
    </section>
</x-layouts.panel>
