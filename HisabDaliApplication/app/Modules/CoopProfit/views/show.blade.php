{{-- M49.05 Step 1 of a year: what it earned, and whether it can be shared. Needs what ProfitController::show gives. Added by hand (batch 31). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('coop_profit.show.'.$k, $v); $profit = (int) $year['profit'];
@endphp
<x-layouts.panel :title="__('coop_profit.title')">
    @include('coop_profit::partials.steps', ['at' => 'show'])
    <section class="card mb-4 max-w-2xl">
        <p class="text-sm text-gray-600">{{ $w(($close ? '' : 'draft_').($profit < 0 ? ($close ? 'loss_is' : 'loss') : 'profit')) }}</p><p @class(['text-2xl font-semibold tabular-nums', 'text-red-700' => $profit < 0])>{{ Money::show(abs($profit)) }}</p>
        @if ($close)<p class="mt-1 text-sm text-gray-600">{{ $w('income') }} {{ Money::show($close->income_paisa) }} · {{ $w('cost') }} {{ Money::show($close->expense_paisa) }}</p>@endif
    </section>
    <div class="max-w-2xl space-y-3 text-sm">
        @if ($year['state'] === 'running')<p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ $w('running') }}</p>
        @elseif (! $close)
            <p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ $w('close_first') }}</p>
            @if ($mayClose)<p><a href="{{ route('panel.year_close.show', $year['starts_on']) }}" class="btn-primary">{{ $w('close') }}</a></p>@else<p>{{ $w('ask_close') }}</p>@endif
        @elseif ($profit <= 0)<p class="rounded-lg bg-gray-100 px-3 py-2">{{ $w($profit < 0 ? 'loss' : 'zero') }}</p>
        @else
            @if ($losses > 0)<p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ $w('losses', ['sum' => Money::show($losses)]) }}</p>@endif
            <p class="text-gray-700">{{ $w('cash') }} @allowed('core.ledger.ledger.view')<a href="{{ route('panel.money_accounts.index') }}" class="underline">{{ $w('cash_link') }}</a>@endallowed</p>
            @if ($may)<p><a href="{{ route('panel.coop_profit.keep', $year['starts_on']) }}" class="btn-primary">{{ $w($share ? 'go_on' : 'start') }}</a></p>
            @elseif ($share)<p><a href="{{ route('panel.coop_profit.parts', $year['starts_on']) }}" class="btn-secondary">{{ __('coop_profit.list.title') }}</a></p>
            @else<p>{{ $w('not_started') }}</p>@endif
        @endif
        @foreach ($undone as $old)<p class="text-gray-600">{{ $w('undone', ['date' => Display::date($old->decided_on)]) }}</p>@endforeach
    </div>
</x-layouts.panel>
