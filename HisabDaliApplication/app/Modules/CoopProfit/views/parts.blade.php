{{-- M49.05 Step 4: everybody's part, for the meeting; one of them can be changed with a reason. Needs what ProfitController::parts gives. Added by hand (batch 31). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('coop_profit.list.'.$k, $v); $first = $year['starts_on'];
@endphp
<x-layouts.panel :title="$w('title')">
    @include('coop_profit::partials.steps', ['at' => 'parts'])
    <div class="grid max-w-4xl gap-4">
        <section class="card max-w-2xl">@include('coop_profit::partials.sums')
            <p class="mt-2 text-sm text-gray-700">@if ($share->way){{ __('coop_profit.way.ways.'.$share->way) }}@if ($share->way === 'both') ({{ Display::number($share->shares_bp / 100) }}% + {{ Display::number((10000 - $share->shares_bp) / 100) }}%)@endif @if (in_array($share->way, ['shares', 'both'], true)) · {{ __('coop_profit.way.'.$share->shares_by) }}@endif @endif</p>
            @if ($may)<p class="mt-2 flex flex-wrap gap-x-4 text-sm"><a href="{{ route('panel.coop_profit.keep', $first) }}" class="underline">{{ $w('keeps') }}</a><a href="{{ route('panel.coop_profit.way', $first) }}" class="underline">{{ $w('ways') }}</a></p>@endif</section>
        @if ($problem)<p class="alert-error max-w-2xl" role="alert">{{ $problem }}</p>
            @if ($may)@foreach ($changed as $c)<form method="POST" action="{{ route('panel.coop_profit.change', $first) }}" class="flex flex-wrap items-center gap-2 text-sm">@csrf<input type="hidden" name="party_id" value="{{ $c->party_id }}"><input type="hidden" name="do" value="back"><span>{{ $c->party?->name }}: {{ Money::show($c->set_paisa) }}</span><button type="submit" class="btn-secondary">{{ $w('back') }}</button></form>@endforeach @endif
        @endif
        @error('parts')<p class="alert-error max-w-2xl" role="alert">{{ $message }}</p>@enderror
        @if ($member && $part)<section id="change" class="card max-w-2xl border-emerald-600"><h2 class="font-semibold">{{ $w('change_title', ['name' => $member->name]) }}</h2><p class="help mb-2">{{ $w('change_help') }}</p>
            <form method="POST" action="{{ route('panel.coop_profit.change', $first) }}" class="space-y-3" novalidate>@csrf<input type="hidden" name="party_id" value="{{ $member->getKey() }}">
                <x-form.number name="sum" :label="$w('sum')" :value="Money::toTaka($part->paisa)" /><x-form.text name="why" :label="__('coop_profit.fields.why')" :value="$part->why" maxlength="200" />
                <p class="flex flex-wrap gap-2"><button type="submit" name="do" value="sum" class="btn-primary">{{ $w('save') }}</button><button type="submit" name="do" value="out" class="btn-secondary">{{ $w('out') }}</button>@if ($part->changed)<button type="submit" name="do" value="back" class="btn-secondary">{{ $w('back') }}</button>@endif<a href="{{ route('panel.coop_profit.parts', $first) }}" class="btn-link">{{ $w('close') }}</a></p></form></section>@endif
        @if (! $problem)
            <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ $w('title') }}: {{ $w('total', ['n' => Display::number($parts->where('paisa', '>', 0)->count()), 'sum' => Money::show((int) $parts->sum('paisa'))]) }}</h2>
                <p class="flex flex-wrap gap-2 text-sm"><a href="{{ route('panel.coop_profit.print', $first) }}" class="btn-secondary">{{ $w('print') }}</a>@if (Access::allows('core.report.report.export'))<a href="{{ route('panel.coop_profit.excel', $first) }}" class="btn-secondary">{{ $w('excel') }}</a>@endif</p></div>
            @if ($sums['members'] === 0)<p class="card text-sm text-gray-600">{{ $w('nobody') }}</p>@else @include('coop_profit::partials.people', ['edit' => $may ? $first : null])
                <p class="help">{{ $w('left_help') }}</p>@endif
            <p class="help">{{ $w('private') }}</p>
            @if ($may)<p><a href="{{ route('panel.coop_profit.agree', $first) }}" class="btn-primary">{{ $w('next') }}</a></p>@endif
        @endif
    </div>
</x-layouts.panel>
