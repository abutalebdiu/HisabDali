{{-- M77.05 Papers by bill: not ready (late ones first), ready and not collected, handed over. Needs $bills (a page, with lines), $people (names, only for who may see them), $sms (bill => kinds that went), $owed (bill => paisa; empty = say nothing), $record, $send (may open the page of an SMS), and what partials.nav needs. Added by hand (batch 45). --}}
@php
    use App\Modules\DiagReady\Support\Ready; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('diag_ready.'.$k, $v); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
@endphp
<x-layouts.panel :title="$w('title')">
    @include('diag_ready::partials.nav')
    @if ($bills->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('empty.'.($n !== '' ? 'n' : $list)) }}</p>@endif
    <div class="max-w-3xl space-y-3">@foreach ($bills as $bill)@php $id = (string) $bill->getKey(); $papers = Ready::papers($bill); @endphp
        <section class="card"><div class="mb-1 flex flex-wrap items-start justify-between gap-2"><div><h2 class="font-semibold"><a href="{{ route('panel.diag_bills.show', $bill) }}" class="btn-link !px-0">{{ $bill->label() }}</a> <span class="text-sm font-normal text-gray-600">{{ Display::date($bill->day) }}</span></h2>
            @isset($people[(string) $bill->patient_id])<p class="text-sm">{{ $people[(string) $bill->patient_id] }}</p>@endisset
            @if ($bill->ready_by && in_array($papers, ['waiting', 'part'], true))<p @class(['text-sm', 'text-amber-800' => Ready::late($bill), 'text-gray-600' => ! Ready::late($bill)])>{{ $w('promised', ['time' => $time($bill->ready_by)]) }}@if (Ready::late($bill)) · {{ $w('late') }}@endif</p>@endif</div>
            <div class="text-right text-sm"><p>{{ $w('papers.'.$papers) }}</p>@if ($send && in_array($papers, ['ready', 'part'], true))<a href="{{ route('panel.diag_ready.sms', $bill) }}" class="btn-link !px-0">{{ isset($sms[$id]) ? $w('message.sent') : $w('do.sms') }}</a>@endif</div></div>
            @if ($papers !== 'none')@include('diag_ready::partials.papers', ['owed' => $owed[$id] ?? 0])@endif</section>@endforeach</div>
    <div class="mt-3 max-w-3xl">{{ $bills->links() }}</div>
</x-layouts.panel>
