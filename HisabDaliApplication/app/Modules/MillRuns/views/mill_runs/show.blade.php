{{-- M61.01 One run: what went in, what came out, percent of each, what a kilo of rice costs, his own average, taking it back. Needs $run, $f, $maund, $money, $mayUndo. Added by hand (batch 37). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MillRuns\Models\MillRun; use App\Modules\MillRuns\Support\Kilos; use App\Support\Display;
    $mill = $run->kind === MillRun::MILL; $rice = Kilos::pct($f['rice'], $f['in']);
@endphp
<x-layouts.panel :title="__('mill_runs.kinds.'.$run->kind)">
    <a href="{{ route('panel.mill_runs.index') }}" class="btn-link !px-0">← {{ __('mill_runs.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('mill_runs.kinds.'.$run->kind) }}: {{ $run->item?->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($run->day), Display::digits((string) $run->operation?->code), $run->way ? __('mill_runs.ways.'.$run->kind.'.'.$run->way) : null, $run->days !== null ? __('mill_runs.n_days', ['n' => Display::number($run->days)]) : null])) }}</p>
    @if (! $run->isDone())<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('mill_runs.undone_why', ['reason' => $run->undo_reason]) }}</p>@endif

    <section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('mill_runs.parts.out.'.$run->kind) }}"><ul class="divide-y divide-gray-100 text-sm">
        <li class="flex justify-between gap-3 px-4 py-3"><span class="font-medium">{{ __('mill_runs.show.in') }}</span><span class="text-right"><span class="font-semibold">{{ Kilos::text($f['in'], $maund) }}</span>@if ($money)<span class="block text-gray-600">{{ Money::show($f['cost']) }}</span>@endif</span></li>
        @foreach ($f['lines'] as $l)
            <li class="flex justify-between gap-3 px-4 py-3"><span class="font-medium">{{ $l['name'] }}<span class="block font-normal text-gray-600">{{ Kilos::pctText($l['pct']) }}</span></span><span class="text-right"><span class="font-semibold">{{ $mill ? Kilos::kg($l['qty']) : Kilos::text($l['qty'], $maund) }}</span>@if ($money)<span class="block text-gray-600">{{ Money::show($l['value']) }}</span>@endif</span></li>
        @endforeach
        <li class="flex justify-between gap-3 px-4 py-3"><span>{{ __('mill_runs.show.lost.'.$run->kind) }}<span class="block text-gray-600">{{ Kilos::pctText($f['lost_pct']) }}</span></span><span>{{ Kilos::kg($f['lost']) }}</span></li>
    </ul></section>

    @if ($mill)
        <dl class="mb-4 grid max-w-3xl grid-cols-1 gap-2 sm:grid-cols-3">
            <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('mill_runs.show.per_maund') }}</dt><dd class="font-semibold">{{ Kilos::kg($f['in'] > 0 ? \App\Modules\Stock\Support\Num::mulDiv($f['rice'], $maund, $f['in']) : 0) }}</dd></div>
            @if ($money && $f['rice'] > 0)
                <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('mill_runs.show.kilo') }}</dt><dd class="font-semibold">{{ Money::show(Kilos::price($f['rice_value'], $f['rice'])) }}</dd></div>
                @if ($f['costs'] !== null)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('mill_runs.show.kilo_all') }}</dt><dd class="font-semibold">{{ Money::show(Kilos::price($f['rice_value'] + $f['costs'], $f['rice'])) }}</dd></div>@endif
            @endif
        </dl>
        @if ($money)<p class="help mb-4 max-w-3xl">{{ __('mill_runs.show.kilo_help') }} @if ($f['costs'] !== null){{ __('mill_runs.show.kilo_all_help', ['sum' => Money::show($f['costs'])]) }}@endif</p>@endif
        @if ($run->isDone())<p class="card mb-4 max-w-3xl text-sm">@if ($f['own']['pct'] === null){{ __('mill_runs.show.first') }}@else{{ __('mill_runs.show.'.($rice > $f['own']['pct'] ? 'more' : ($rice < $f['own']['pct'] ? 'less' : 'same')), ['now' => Kilos::pctText($rice), 'own' => Kilos::pctText($f['own']['pct']), 'n' => Display::number($f['own']['n']), 'by' => Display::quantity(round(abs($rice - $f['own']['pct']), 1))]) }}@endif</p>@endif
    @elseif ($f['dry'] !== null)
        <section class="card mb-4 max-w-3xl space-y-1 text-sm"><p>{{ __('mill_runs.show.moisture', ['from' => Kilos::pctText((float) $run->moisture_from), 'to' => Kilos::pctText((float) $run->moisture_to), 'want' => Kilos::text($f['dry']['want'], $maund)]) }}</p>
            <p class="font-medium">{{ $f['dry']['more'] === 0 ? __('mill_runs.show.dry_same') : __('mill_runs.show.dry_'.($f['dry']['more'] < 0 ? 'less' : 'more'), ['kg' => Kilos::kg(abs($f['dry']['more']))]) }}</p><p class="help">{{ __('mill_runs.show.moisture_help') }}</p></section>
    @endif
    @if ($run->note)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ $run->note }}</p>@endif
    @if ($run->voucher && $money && Route::has('panel.vouchers.show') && \App\Support\Access\Access::allows('core.ledger.voucher.view'))<p class="mb-4 text-sm"><a class="btn-link !px-0" href="{{ route('panel.vouchers.show', $run->voucher_id) }}">{{ __('mill_runs.show.books') }}</a></p>@endif
    @if ($mayUndo)
        <details class="card max-w-3xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('mill_runs.undo') }}</summary>
            <form method="POST" action="{{ route('panel.mill_runs.undo', $run) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('mill_runs.fields.reason')" required maxlength="200" :help="__('mill_runs.help.undo')" /><button type="submit" class="btn-danger">{{ __('mill_runs.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
