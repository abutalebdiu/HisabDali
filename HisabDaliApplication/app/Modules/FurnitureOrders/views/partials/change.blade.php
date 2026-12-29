{{-- M71.01 One change of a quote or an order: before and now. Prices only with $see. Needs $c, $see. Added by hand (batch 42). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $day = fn (?string $d) => $d ? Display::date(CarbonImmutable::parse($d)) : '…';
    $say = function (array $side) use ($see, $day) {
        $out = [];
        foreach ((array) ($side['pieces'] ?? []) as $p) { $out[] = Display::digits($p['text']).' × '.Display::number($p['qty']).($see ? ' · '.($p['price'] === null ? __('furniture_orders.no_price') : Money::show((int) $p['price'])) : ''); }
        foreach (['ready_on' => 'fields.ready_on', 'valid_until' => 'fields.valid_until'] as $k => $word) { array_key_exists($k, $side) && $out[] = __('furniture_orders.'.$word).': '.$day($side[$k]); }
        foreach ($see ? ['discount', 'total'] : [] as $k) { array_key_exists($k, $side) && $out[] = __('furniture_orders.show.'.$k).': '.Money::show((int) $side[$k]); }
        return $out;
    };
    $before = $say((array) $c->before); $after = $say((array) $c->after);
@endphp
<p>{{ Display::date($c->created_at->timezone('Asia/Dhaka')) }}@if ($c->creator) · {{ $c->creator->name }}@endif @if ($c->reason) · {{ $c->reason }}@endif</p>
@if ($before === $after)<p class="text-gray-600">{{ __('furniture_orders.show.price_changed') }}</p>
@else<p class="text-gray-600">{{ __('furniture_orders.show.before') }}: {{ implode('; ', $before) }}</p><p>{{ __('furniture_orders.show.after') }}: {{ implode('; ', $after) }}</p>@endif
