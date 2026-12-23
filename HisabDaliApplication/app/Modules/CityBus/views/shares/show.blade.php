{{-- M40.03 A time that was shared, as it was worked out then (/panel/bus_shares/{id}). Needs $share, $isLast, $blocked, $reason. Added by hand (batch 26). --}}
@php use App\Modules\CityBus\Support\Owners; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('bus_shares.shared_one')">
    <a href="{{ route('panel.bus_shares.preview', $share->asset_id) }}" class="btn-link !px-0">← {{ __('bus_shares.history') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ Vehicles::label($share->asset) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ Display::date($share->from_on) }} – {{ Display::date($share->to_on) }} · {{ __('bus_shares.states.'.$share->state) }}</p>
    @if (! $share->stands())<p class="alert-error mb-4" role="status">{{ __('bus_shares.undone_line', ['day' => Display::date($share->undone_at?->setTimezone('Asia/Dhaka')), 'reason' => $share->undo_reason]) }}</p>@endif
    <section class="card mb-4">
        @include('city_bus::shares._sums', ['s' => ['income' => $share->income_paisa, 'cost' => $share->cost_paisa, 'late' => $share->late_paisa, 'carried' => $share->carried_paisa, 'fee' => $share->fee_paisa, 'result' => $share->result_paisa, 'days_run' => $share->days_run]])
        <h2 class="mb-1 mt-4 font-semibold">{{ __('bus_shares.who_gets') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($share->parts as $p)<li class="flex justify-between gap-3 py-2"><span>@if ($p->party_id)<a href="{{ route('panel.bus_owners.show', $p->party_id) }}" class="hover:underline">{{ $p->name() }}</a>@else{{ $p->name() }}@endif <span class="text-gray-500">({{ Owners::percent($p->percent_bp) }})</span></span><span class="font-medium">{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul>
        <p class="mt-2 text-xs text-gray-500">{{ __('bus_shares.by', ['name' => $share->creator?->name ?? '—', 'day' => Display::date($share->created_at->setTimezone('Asia/Dhaka'))]) }}@if ($share->voucher) · <a href="{{ route('panel.vouchers.show', $share->voucher) }}" class="hover:underline">{{ __('city_bus.actions.voucher', ['number' => Display::digits($share->voucher->number)]) }}</a>@else · {{ __('bus_shares.none_posted') }}@endif</p>
    </section>
    <section class="card mb-4">
        <ul class="divide-y divide-gray-100 text-sm">@foreach ((array) $share->detail as $line)<li @class(['flex justify-between gap-3 py-2', 'text-gray-400' => ! ($line['counts'] ?? true)])><span>{{ $line['name'] }}@if (! ($line['counts'] ?? true)) ({{ __('bus_shares.kinds.left_out') }})@endif</span><span>{{ Money::signed($line['side'] === 'income' ? $line['paisa'] : -$line['paisa']) }}</span></li>@endforeach</ul>
    </section>
    @if ($share->stands() && $isLast)
        @allowed('transport.city_bus.share.manage')
        @if ($blocked)<p class="text-sm text-gray-500">{{ $blocked }}</p>
        @else
            <details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('bus_shares.undo') }}</summary><p class="help">{{ __('bus_shares.help.undo') }}</p>
                <form method="POST" action="{{ route('panel.bus_shares.undo', $share) }}" class="mt-2 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('city_bus.fields.reason')" required minlength="{{ $reason[0] }}" maxlength="{{ $reason[1] }}" /><button type="submit" class="btn-danger">{{ __('bus_shares.undo') }}</button></form></details>
        @endif
        @endallowed
    @endif
</x-layouts.panel>
