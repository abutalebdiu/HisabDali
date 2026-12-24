{{-- M49.02 What one press wrote: receipts, the cash to compare, taking back. Needs what SheetController::show gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $total = $saved + $fines; $old = $sheet->kind === 'old'; @endphp
<x-layouts.panel :title="__('coop_savings.sheets.one')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $old ? __('coop_savings.sheets.old') : __('coop_savings.sheets.one') }}: {{ Display::date($sheet->day) }}</h1>
    @include('coop_savings::partials.nav')
    @if (session('one') && ! $old)<p class="mb-3 flex flex-wrap gap-2"><a href="{{ route('panel.coop_savings.member', session('one')) }}" class="btn-secondary">{{ __('coop_savings.sheets.to_member') }}</a></p>@endif
    <div class="card mb-3 max-w-3xl text-sm">
        <p class="text-2xl font-semibold tabular-nums">{{ SheetList::sum($total) }}</p>
        <p class="text-gray-700">{{ __('coop_savings.sheets.sums', ['saved' => SheetList::sum($saved), 'fines' => SheetList::sum($fines)]) }}</p>
        <p class="text-gray-600">@if (! $old){{ $sheet->account?->label() }} · @endif{{ __('coop_savings.sheets.by', ['name' => $sheet->creator?->name ?? '']) }}@if ($sheet->group_words) · {{ $sheet->group_words }}@endif @if ($sheet->note) · {{ $sheet->note }}@endif</p>
        @if ($sheet->counted_paisa !== null)<p @class(['mt-1', 'text-emerald-800' => $sheet->counted_paisa === $total, 'text-amber-800' => $sheet->counted_paisa !== $total])>{{ __('coop_savings.sheets.counted.'.($sheet->counted_paisa <=> $total), ['counted' => SheetList::sum($sheet->counted_paisa), 'gap' => SheetList::sum(abs($sheet->counted_paisa - $total))]) }}</p>@endif
        @if ($old)<p class="mt-1 text-gray-600">{{ __('coop_savings.old.no_cash') }}</p>@endif
    </div>
    <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">
        @foreach ($vouchers as $of) @php $r = $of->first(); $stands = $r->stands(); @endphp
            <li class="px-4 py-3"><div class="flex justify-between gap-3"><span class="min-w-0"><a href="{{ route('panel.coop_savings.member', $r->party_id) }}" class="font-medium text-emerald-800">{{ $r->party?->name }}</a>
                @if ((int) $of->sum('fine_paisa') > 0)<span class="block text-gray-600">{{ __('coop_savings.sheets.with_fine', ['sum' => SheetList::sum((int) $of->sum('fine_paisa'))]) }}</span>@endif
                @if ($r->fine_why)<span class="block text-gray-600">{{ __('coop_savings.sheets.fine_left', ['why' => $r->fine_why]) }}</span>@endif
                @if (! $stands)<span class="block text-red-700">{{ __('coop_savings.undone') }}: {{ $r->voucher?->reversal_reason }}</span>@endif</span>
                <span class="shrink-0 text-right"><span @class(['font-semibold tabular-nums', 'line-through' => ! $stands])>{{ SheetList::sum((int) $of->sum('saving_paisa') + (int) $of->sum('fine_paisa')) }}</span>@if (! $old && $stands)<a href="{{ route('panel.coop_savings.receipt', $r) }}" class="block text-xs underline">{{ __('coop_savings.buttons.receipt') }}</a>@endif</span></div>
                @if ($stands && $mayUndo)@include('coop_savings::partials.undo', ['action' => route('panel.coop_savings.row.undo', $r), 'title' => __('coop_savings.buttons.undo'), 'id' => $r->getKey()])@endif</li>
        @endforeach
    </ul>
    <div class="mt-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">@if ($may['record'] && ! $old)<a href="{{ route('panel.coop_savings.index', ['day' => $sheet->day->toDateString()]) }}" class="btn-primary">{{ __('coop_savings.sheets.more') }}</a>@endif
        @if ($mayUndo && $total > 0 && $vouchers->count() > 1)<div>@include('coop_savings::partials.undo', ['action' => route('panel.coop_savings.sheet.undo', $sheet), 'title' => __('coop_savings.buttons.undo_all'), 'id' => 'all'])</div>@endif</div>
</x-layouts.panel>
