{{-- M49.05 The members with their parts, one row each. Needs $parts (ProfitPlan::parts), $share; on wish $edit (first day of the year: a link to change each). Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_profit.list.'.$k, $v); $edit = $edit ?? null; @endphp
<ul class="card divide-y divide-gray-100 !p-0 text-sm">
    @foreach ($parts as $p)
        @php $from = $share->way === 'equal' ? [] : array_filter([
            in_array($share->way, ['shares', 'both'], true) ? ($share->shares_by === 'end' ? $w('shares', ['n' => Display::number($p->shares)]) : $w('months', ['n' => Display::number($p->share_months)])) : null,
            in_array($share->way, ['savings', 'both'], true) ? $w('saving', ['sum' => Money::show($p->saving)]) : null,
            $share->way === 'both' && ! $p->changed ? $w('by_shares', ['sum' => Money::show($p->by_shares)]) : null, $share->way === 'both' && ! $p->changed ? $w('by_savings', ['sum' => Money::show($p->by_savings)]) : null]); @endphp
        <li class="flex items-start justify-between gap-3 px-4 py-3"><span class="min-w-0"><span class="block text-base font-medium">{{ $p->number ? Display::number($p->number).'. ' : '' }}{{ $p->name }}</span>
            @if ($from !== [])<span class="block text-gray-600">{{ implode(' · ', $from) }}</span>@endif
            @if ($p->former)<span class="block text-amber-800">{{ $w('former') }}</span>@endif
            @if ($p->changed)<span class="block text-amber-800">{{ $w('changed', ['why' => $p->why]) }}@if ($p->ruled !== null) ({{ $w('ruled', ['sum' => Money::show($p->ruled)]) }})@endif</span>@endif</span>
            <span class="shrink-0 text-right"><strong class="block text-base tabular-nums">{{ Money::show($p->paisa) }}</strong>@if ($edit)<a href="{{ route('panel.coop_profit.parts', [$edit, 'member' => $p->id]) }}#change" class="underline" aria-label="{{ $w('change_title', ['name' => $p->name]) }}">{{ $w('change') }}</a>@endif</span></li>
    @endforeach
</ul>
