{{-- M49.05 A year that was shared: the sums, who got what, and taking it back. Needs what ProfitController::show gives. Added by hand (batch 31). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('coop_profit.booked.'.$k, $v); $l = fn (string $k, array $v = []) => __('coop_profit.list.'.$k, $v); $first = $year['starts_on'];
    $sums = collect(['profit', 'reserve', 'bad', 'dev', 'other', 'losses', 'members'])->mapWithKeys(fn ($k) => [$k => (int) $share->{$k.'_paisa'}])->all();
@endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-1 text-sm"><a href="{{ route('panel.coop_profit.index') }}" class="btn-link !px-0">← {{ __('coop_profit.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}: {{ __('coop_profit.year', ['year' => Display::digits($year['name'])]) }}</h1>
    <p class="mb-3 text-sm text-gray-700">{{ implode(' · ', array_filter([$w('on', ['date' => Display::date($share->decided_on)]), $meeting, $share->decided_words, $share->booker ? $w('by', ['name' => $share->booker->name]) : null])) }}</p>
    <section class="card mb-4 max-w-2xl">@include('coop_profit::partials.sums')
        @if ($share->way && $share->members_paisa > 0)<p class="mt-2 text-sm text-gray-700">{{ __('coop_profit.way.ways.'.$share->way) }}@if ($share->way === 'both') ({{ Display::number($share->shares_bp / 100) }}% + {{ Display::number((10000 - $share->shares_bp) / 100) }}%)@endif</p>@endif
        <p class="mt-2 text-sm">{{ $w('vouchers') }}: @foreach ($vouchers as $v)<a href="{{ route('panel.vouchers.show', $v) }}" class="mr-2 font-mono underline">{{ $v->number }}</a>@endforeach</p></section>
    <p class="mb-4 flex flex-wrap gap-2 text-sm">@if ($may)<a href="{{ route('panel.coop_profit.pay') }}" class="btn-primary">{{ $w('pay') }}</a>@endif<a href="{{ route('panel.coop_profit.print', $first) }}" class="btn-secondary">{{ $l('print') }}</a>@if (Access::allows('core.report.report.export'))<a href="{{ route('panel.coop_profit.excel', $first) }}" class="btn-secondary">{{ $l('excel') }}</a>@endif</p>
    <div class="max-w-4xl"><h2 class="mb-2 font-semibold">{{ $l('title') }}: {{ $l('total', ['n' => Display::number($share->people), 'sum' => Money::show($share->members_paisa)]) }}</h2>
        @if ($parts->isEmpty())<p class="card text-sm text-gray-600">{{ $l('nobody') }}</p>@else @include('coop_profit::partials.people')@endif</div>
    @if ($mayUndo)<section class="card mt-4 max-w-2xl"><p class="text-sm text-gray-700">{{ $w($taken ? 'taken' : 'undo_help') }}</p>@unless ($taken)@include('coop_profit::partials.undo', ['action' => route('panel.coop_profit.undo', $first), 'title' => $w('undo'), 'id' => 'share'])@endunless</section>@endif
</x-layouts.panel>
