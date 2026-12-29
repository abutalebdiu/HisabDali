{{-- M67.05 One reckoning (/panel/baker_wages/runs/{run}): what he made by good, sum, given, left, slip, taking it back. Needs what BakerWageReckonController::show gives. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('baker_wages.run.title', ['name' => $run->party->name])">
    <a href="{{ route('panel.baker_wages.person', $run->party_id) }}" class="btn-link !px-0">← {{ $run->party->name }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('baker_wages.run.title', ['name' => $run->party->name]) }}</h1><p class="mb-3 text-gray-700">{{ $run->days() }}</p>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @unless ($run->stands())<p class="alert-error max-w-3xl">{{ __('baker_wages.run.undone') }}</p>@endunless
    <div class="max-w-3xl space-y-4">
        <section class="card"><ul class="divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="flex justify-between gap-3 py-2"><span>{{ $r['what'] }}@if ($r['n'] !== '') <span class="text-gray-600">{{ $r['n'] }}</span>@endif</span><span class="tabular-nums">{{ $r['n'] !== '' && $r['paisa'] === 0 ? '' : Money::signed($r['paisa']) }}</span></li>@endforeach</ul>
            <dl class="mt-2 space-y-1 border-t border-gray-200 pt-2 text-sm"><div class="flex justify-between font-semibold"><dt>{{ __('baker_wages.slip.total') }}</dt><dd class="tabular-nums">{{ Money::show($run->total_paisa) }}</dd></div>
                @if ($run->stands())@if ($sums['before'] !== 0)<div class="flex justify-between"><dt>{{ __('baker_wages.slip.'.($sums['before'] > 0 ? 'before' : 'ahead')) }}</dt><dd class="tabular-nums">{{ Money::show(abs($sums['before'])) }}</dd></div>@endif
                <div class="flex justify-between"><dt>{{ __('baker_wages.slip.paid') }}</dt><dd class="tabular-nums">{{ Money::show($sums['paid']) }}</dd></div><div class="flex justify-between font-semibold"><dt>{{ __('baker_wages.slip.'.($sums['left'] < 0 ? 'left_ahead' : 'left')) }}</dt><dd class="tabular-nums">{{ Money::show(abs($sums['left'])) }}</dd></div>@endif</dl></section>
        @if ($run->stands())
            <div class="flex flex-wrap gap-2">@if ($manage && $owed > 0)<a href="{{ route('panel.baker_wages.pay', ['person' => $run->party_id]) }}" class="btn-primary">{{ __('baker_wages.buttons.pay_now') }}</a>@endif<a href="{{ route('panel.baker_wages.slip', $run) }}" class="btn-secondary">{{ __('baker_wages.slip.title') }}</a></div>
            <section class="card"><label for="slip_text" class="label">{{ __('baker_wages.slip.copy') }}</label><textarea id="slip_text" class="input" rows="7" readonly onclick="this.select()">{{ $text }}</textarea></section>
            @if ($mayUndo)<section class="card">@include('baker_wages::partials.undo', ['action' => route('panel.baker_wages.undo', $run), 'title' => __('baker_wages.buttons.undo_run'), 'help' => __('baker_wages.run.undo_help'), 'id' => 'run'])</section>@endif
        @endif
    </div>
</x-layouts.panel>
