{{-- M62.04 One reckoning (/panel/tailor_wages/runs/{run}): pieces by garment, sum, given, left, slip, taking it back. Needs what TailorWageReckonController::show gives. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_wages.run.title', ['name' => $run->party->name])">
    <a href="{{ route('panel.tailor_wages.person', $run->party_id) }}" class="btn-link !px-0">← {{ $run->party->name }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('tailor_wages.run.title', ['name' => $run->party->name]) }}</h1><p class="mb-3 text-gray-700">{{ $run->days() }}</p>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @unless ($run->stands())<p class="alert-error max-w-3xl">{{ __('tailor_wages.run.undone') }}</p>@endunless
    <div class="max-w-3xl space-y-4">
        <section class="card"><ul class="divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="flex justify-between gap-3 py-2"><span>{{ $r['what'] }}@if ($r['n'] > 0) × {{ Display::number($r['n']) }}@endif</span><span class="tabular-nums">{{ Money::show($r['paisa']) }}</span></li>@endforeach</ul>
            <dl class="mt-2 space-y-1 border-t border-gray-200 pt-2 text-sm"><div class="flex justify-between font-semibold"><dt>{{ __('tailor_wages.slip.total') }}</dt><dd class="tabular-nums">{{ Money::show($run->total_paisa) }}</dd></div>
                @if ($run->stands())@if ($sums['before'] !== 0)<div class="flex justify-between"><dt>{{ __('tailor_wages.slip.'.($sums['before'] > 0 ? 'before' : 'ahead')) }}</dt><dd class="tabular-nums">{{ Money::show(abs($sums['before'])) }}</dd></div>@endif
                <div class="flex justify-between"><dt>{{ __('tailor_wages.slip.paid') }}</dt><dd class="tabular-nums">{{ Money::show($sums['paid']) }}</dd></div><div class="flex justify-between font-semibold"><dt>{{ __('tailor_wages.slip.'.($sums['left'] < 0 ? 'left_ahead' : 'left')) }}</dt><dd class="tabular-nums">{{ Money::show(abs($sums['left'])) }}</dd></div>@endif</dl></section>
        @if ($run->stands())
            <div class="flex flex-wrap gap-2">@if ($manage && $owed > 0)<a href="{{ route('panel.tailor_wages.pay', ['person' => $run->party_id]) }}" class="btn-primary">{{ __('tailor_wages.buttons.pay_now') }}</a>@endif<a href="{{ route('panel.tailor_wages.slip', $run) }}" class="btn-secondary">{{ __('tailor_wages.slip.title') }}</a></div>
            <section class="card"><label for="slip_text" class="label">{{ __('tailor_wages.slip.copy') }}</label><textarea id="slip_text" class="input" rows="7" readonly onclick="this.select()">{{ $text }}</textarea></section>
            @if ($run->lines->whereNotNull('tag')->isNotEmpty())<details class="card text-sm"><summary class="cursor-pointer font-semibold">{{ __('tailor_wages.reckon.pieces') }}</summary><p class="mt-2 tabular-nums">{{ $run->lines->whereNotNull('tag')->map(fn ($l) => Display::digits($l->tag))->unique()->implode(', ') }}</p></details>@endif
            @if ($mayUndo)<section class="card">@include('tailor_wages::partials.undo', ['action' => route('panel.tailor_wages.undo', $run), 'title' => __('tailor_wages.buttons.undo_run'), 'help' => __('tailor_wages.run.undo_help'), 'id' => 'run'])</section>@endif
        @endif
    </div>
</x-layouts.panel>
