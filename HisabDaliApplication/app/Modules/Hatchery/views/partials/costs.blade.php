{{-- M85.05 What was used, and from whom (hatchery act, section 12(2)). Needs $costs, $money, $mayUndo. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($costs as $c)
        @php $gone = $c->isUndone(); $who = $c->party?->name ?? $c->from_whom; @endphp
        <li @class(['py-3', 'text-gray-500' => $gone])>
            <div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ __('hatchery.kinds.'.$c->kind) }}: {{ $c->name }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($c->day), $c->qty !== null ? StockPick::amount((float) $c->qty, $c->unit) : null, $who ? __('hatchery.used_from', ['who' => $who]) : __('hatchery.used_unknown'), $c->note])) }}</span>
                @if ($gone)<span class="block">{{ __('hatchery.why_undone', ['reason' => $c->undo_reason]) }}</span>@endif</span>
                @if ($money && $c->cost_paisa !== null)<span @class(['shrink-0 font-semibold', 'line-through' => $gone])>{{ Money::show($c->cost_paisa) }}</span>@endif</div>
            @if ($mayUndo && ! $gone)@include('hatchery::partials.undo', ['url' => route('panel.hatchery.costs.undo', $c), 'id' => $c->getKey(), 'word' => __('hatchery.undo'), 'help' => __('hatchery.help.undo')])@endif
        </li>
    @endforeach
</ul>
