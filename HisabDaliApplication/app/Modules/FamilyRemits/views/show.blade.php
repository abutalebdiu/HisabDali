{{-- M53.04 One of them: what came, where it went, what is left, and what to send to who sent it. Needs $remit, $made, $stands, $sums, $letter, $records, $manages. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('family_remits.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $cur = $remit->said('currency'); @endphp
<x-layouts.panel :title="$remit->sender() ?? $w('no_sender')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.family_remits.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-2"><div><h1 class="text-xl font-semibold">{{ $remit->sender() ?? $w('no_sender') }}</h1><p class="text-sm text-gray-600">{{ Display::date($remit->voucher->voucher_date) }}@if ($remit->way()) · {{ $w('ways.'.$remit->way()) }}@endif</p></div>
        @if ($manages && $stands)<a href="{{ route('panel.family_remits.edit', $remit) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif</div>
    @if (! $stands)<p class="card max-w-2xl">{{ $w('errors.gone') }}</p>
    @else
        <section class="card mb-4 max-w-2xl"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            @foreach (['came' => $made['came'], 'spent' => $made['used'] - $made['put_away'], 'put_away' => $made['put_away'], 'left' => $made['left']] as $k => $paisa)<div><dt class="text-gray-600">{{ $w($k) }}</dt><dd class="text-lg font-semibold">{{ Money::show($paisa) }}</dd></div>@endforeach</dl>
            @if ($made['incentive'] > 0)<p class="mt-2 text-sm">{{ $w('incentive_part', ['sum' => Money::show($made['incentive'])]) }}</p>@endif
            <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">@foreach (array_filter(['by_whom' => $remit->said('by_whom'), 'country' => $remit->said('country'), 'foreign_sum' => $remit->said('foreign_sum') ? Display::number($remit->said('foreign_sum')).' '.$cur : null, 'fee' => (float) ($remit->said('fee') ?? 0) > 0 ? Display::number($remit->said('fee')).' '.$cur : null, 'words' => $remit->voucher->notes]) as $k => $said)<div class="flex justify-between gap-3 border-b border-gray-100 py-1"><dt class="text-gray-600">{{ $f($k) }}</dt><dd class="text-right">{{ $said }}</dd></div>@endforeach</dl></section>
        <div class="grid max-w-4xl gap-4 sm:grid-cols-2">
            @if ($remit->purposes() !== [])<section class="card"><h2 class="font-semibold">{{ $w('planned') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($remit->purposes() as $p)<li class="flex justify-between gap-3 py-2"><span>{{ $p['name'] }}</span><span>{{ Money::show((int) $p['paisa']) }}</span></li>@endforeach</ul></section>@endif
            <section class="card"><h2 class="font-semibold">{{ $w('went') }}</h2>@if ($made['heads'] === [])<p class="mt-1 text-sm text-gray-600">{{ $w('went_none') }}</p>@endif
                <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($made['heads'] as $h)<li class="flex justify-between gap-3 py-2"><span>{{ $h['name'] }}</span><span class="font-semibold">{{ Money::show($h['paisa']) }}</span></li>@endforeach</ul>
                @if ($records && $made['left'] > 0)<a class="btn-link !px-0 text-sm" href="{{ route('panel.family_remits.ticks', ['month' => min(now('Asia/Dhaka')->format('Y-m'), $remit->voucher->voucher_date->format('Y-m'))]) }}">{{ $w('tick_many') }}</a>@endif</section>
        </div>
        @if ($made['uses'] !== [])<section class="card mt-4 max-w-2xl"><h2 class="font-semibold">{{ $w('entries') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($made['uses'] as $u)<li class="py-2"><span class="flex justify-between gap-3"><span class="font-medium">{{ $u['heads'] }}</span><span class="font-semibold">{{ Money::show($u['paisa']) }}</span></span>
            <span class="block text-gray-600">{{ Display::date($u['day']) }}@if ($u['words']) · {{ $u['words'] }}@endif @if ($u['whole'] !== $u['paisa']) · {{ $w('part_of', ['sum' => Money::show($u['whole'])]) }}@endif</span>
            @if ($records)<form method="POST" action="{{ route('panel.family_remits.untick') }}">@csrf<input type="hidden" name="voucher" value="{{ $u['voucher_id'] }}"><button type="submit" class="btn-link !px-0">{{ $w('untick') }}</button></form>@endif</li>@endforeach</ul></section>@endif
        <section class="card mt-4 max-w-2xl"><h2 class="font-semibold">{{ $w('send') }}</h2><p class="help">{{ $w('send_help') }}</p>
            <textarea readonly rows="6" class="input mt-2" aria-label="{{ $w('send') }}">{{ $letter }}</textarea>
            <p class="mt-2 flex flex-wrap gap-3 text-sm"><a class="btn-link !px-0" href="{{ route('panel.family_remits.show', [$remit] + ($sums ? [] : ['sums' => 1])) }}">{{ $w($sums ? 'without_sums' : 'with_sums') }}</a></p>
            <h3 class="mt-3 font-medium">{{ $w('paper.one') }}</h3><p class="mt-1 flex flex-wrap gap-3 text-sm"><a class="btn-link !px-0" href="{{ route('panel.family_remits.print', $remit) }}">{{ __('family.costs.print') }}</a><a class="btn-link !px-0" href="{{ route('panel.family_remits.print', [$remit, 'words' => 1]) }}">{{ $w('paper.with_words') }}</a><a class="btn-link !px-0" href="{{ route('panel.family_remits.export', $remit) }}">{{ __('family.costs.excel') }}</a></p></section>
    @endif
</x-layouts.panel>
