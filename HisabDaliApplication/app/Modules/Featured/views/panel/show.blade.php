{{-- M21.03 One product in front for its seller: state, days, payment, figures day by day. Added by hand (batch 18). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $stage = $row->stage();
@endphp
<x-layouts.panel :title="__('featured.panel.title')">
    <a href="{{ route('panel.featured.index') }}" class="btn-link !px-0 text-sm">← {{ __('featured.panel.title') }}</a>
    <h1 class="mt-1 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $row->listing?->title() }} @include('featured::partials.stage', ['row' => $row])</h1>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit text-sm">
            <p class="mb-3">{{ __('featured.stage_text.'.$stage, ['from' => Display::date($row->from_on), 'to' => Display::date($row->to_on)]) }}</p>
            @if ($stage === 'running' && $row->hold_reason)<p class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-rose-800">{{ __('featured.errors.'.$row->hold_reason) }}</p>
            @elseif ($stage === 'running' && ! $row->listing?->isOnSale())<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('featured.panel.off_sale') }}</p>@endif
            @if ($stage === 'rejected')<p class="mb-3 text-rose-700">{{ __('featured.reason') }}: {{ $row->note }}</p>@endif
            @if ($stage === 'stopped')<p class="mb-3 text-rose-700">{{ __('featured.reason') }}: {{ $row->stop_reason }}</p>@endif
            <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2">
                <dt class="text-gray-500">{{ __('featured.fields.place') }}</dt><dd>{{ $row->placeLabel() }}</dd>
                <dt class="text-gray-500">{{ __('featured.fields.days') }}</dt><dd>{{ Display::number($row->days) }} ({{ Display::date($row->from_on) }} – {{ Display::date($row->to_on) }})</dd>
                <dt class="text-gray-500">{{ __('featured.fee') }}</dt><dd>{{ $row->is_free ? __('featured.free') : Money::show($row->fee_paisa) }}</dd>
                @if ($row->txn_id)
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.method') }}</dt><dd>{{ $row->methodLabel() }}</dd>
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.txn_id') }}</dt><dd class="font-mono">{{ $row->txn_id }}</dd>
                    <dt class="text-gray-500">{{ __('invoice_payments.fields.paid_on') }}</dt><dd>{{ Display::date($row->paid_on) }}</dd>
                @endif
            </dl>
        </section>

        <section class="card lg:col-span-2">
            <h2 class="font-semibold">{{ __('featured.figures.title') }}</h2>
            <div class="my-3 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-lg bg-gray-50 p-3"><p class="text-xl font-semibold">{{ Display::number($sums['views']) }}</p><p class="text-xs text-gray-600">{{ __('featured.figures.views') }}</p></div>
                <div class="rounded-lg bg-gray-50 p-3"><p class="text-xl font-semibold">{{ Display::number($sums['presses']) }}</p><p class="text-xs text-gray-600">{{ __('featured.figures.presses') }}</p></div>
                <div class="rounded-lg bg-gray-50 p-3"><p class="text-xl font-semibold">{{ $sums['views'] === 0 ? '—' : Display::number(intdiv($sums['presses'] * 1000 + intdiv($sums['views'], 2), $sums['views']) / 10).'%' }}</p><p class="text-xs text-gray-600">{{ __('featured.figures.rate') }}</p></div>
            </div>
            <p class="help mb-3">{{ __('featured.figures.help') }}</p>
            @if ($days === [])
                <p class="text-sm text-gray-600">{{ __('featured.figures.none') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('featured.figures.day') }}</th><th class="text-right">{{ __('featured.figures.views') }}</th><th class="text-right">{{ __('featured.figures.presses') }}</th></tr></thead>
                        <tbody>
                            @foreach ($days as $d)
                                <tr><td>{{ Display::date($d['day']) }}</td><td class="text-right">{{ Display::number($d['views']) }}</td><td class="text-right">{{ Display::number($d['presses']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-layouts.panel>
