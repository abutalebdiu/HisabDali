{{-- M77.05 On the page of a bill: where its papers are. Needs $bill; stands outside of every form. Nothing for a bill that is taken back. Added by hand (batch 45). --}}
@php
    use App\Modules\DiagBills\Support\Bills; use App\Modules\DiagReady\Support\PaperSms; use App\Modules\DiagReady\Support\Ready; use App\Modules\DiagPatients\Support\BillPatients; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $place = CurrentBusiness::get(); $papers = Ready::papers($bill); $known = BillPatients::names($place);
    $told = $known && (PaperSms::of($place, [(string) $bill->getKey()])[(string) $bill->getKey()] ?? []) !== []; $wait = in_array($papers, ['ready', 'part'], true) && PaperSms::opens($place);
@endphp
@if ($papers !== 'none')
    <section class="card" id="papers"><div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('diag_ready.title') }}: <span class="font-normal">{{ __('diag_ready.papers.'.$papers) }}</span></h2>
        @if ($wait)<a href="{{ route('panel.diag_ready.sms', $bill) }}" class="btn-link !px-0 text-sm">{{ $told ? __('diag_ready.message.sent') : __('diag_ready.do.sms') }}</a>@endif</div>
        @include('diag_ready::partials.papers', ['record' => Access::allows('health.diagnostic.ready.record'), 'owed' => Ready::warns($place) ? Bills::owed($bill) : 0])
    </section>
@endif
