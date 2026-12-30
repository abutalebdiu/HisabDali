{{-- M81.16 One contract in a list. Needs $c (visits, payments) and $url. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display; $all = $c->visits->where('kind', 'visit'); $owed = $c->owed(); $who = $who ?? $c->buyer_name; @endphp
<li class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
    <a href="{{ $url }}" class="flex flex-wrap items-start gap-2">
        <span class="min-w-0 flex-1"><span class="block font-semibold text-gray-900">{{ $c->planName() }}</span>
            <span class="block text-sm text-gray-600">{{ $who }} · {{ __('service_contracts.list.units', ['n' => Display::number($c->units_count)]) }} · <span class="font-mono">{{ Display::digits($c->number) }}</span></span>
            <span class="block text-sm text-gray-600">@if ($c->state === 'asked'){{ __('service_contracts.list.answer_by', ['time' => W::time($c->answer_by)]) }}@elseif ($c->ran()){{ __('service_contracts.list.done', ['done' => Display::number($all->where('state', 'done')->count()), 'all' => Display::number($all->count())]) }} · {{ __('service_contracts.list.until', ['date' => Display::date($c->ends_on)]) }}@endif</span>
            @if ($owed > 0)<span class="block text-sm font-medium text-amber-800">{{ __('service_contracts.list.owed', ['sum' => Money::show($owed)]) }}</span>@endif</span>
        @include('service_plans::partials.state')
    </a>
</li>
