{{-- M81.16 On the page of a booking that is a visit of a yearly contract, for both sides: which contract, and what other work is less by. Needs $booking; $panel = the provider looks. Added by hand (batch 48). --}}
@if ($booking->service_contract_id !== null && ($contract = App\Modules\ServicePlans\Models\ServiceContract::query()->find($booking->service_contract_id)) !== null)
    @php
        $less = App\Modules\ServicePlans\Support\ContractWords::less($contract); $runs = App\Modules\ServicePlans\Support\ContractOff::runs($contract, $booking); $out = $contract->term('not_included');
        $sees = ($panel ?? false) ? App\Support\Access\Access::allows('commerce.service.plan.view') : (string) $contract->user_id === (string) auth()->id();
    @endphp
    <section class="mt-5 rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-950">
        <p>{{ __('service_contracts.job.note', ['number' => App\Support\Display::digits($contract->number)]) }} @if ($sees)<a href="{{ route(($panel ?? false) ? 'panel.service_contracts.show' : 'account.service_contracts.show', $contract->number) }}" class="font-medium underline">{{ $contract->planName() }}</a>@endif</p>
        @if (filled($out))<p class="mt-1">{{ __('service_contracts.job.not_included', ['what' => $out]) }}</p>@endif
        {{-- Taken off by itself (batch 51); once the work is done the bill says it. --}}
        @if ($less && $booking->state !== 'done')<p class="mt-1 font-medium">{{ $runs ? $less : __('service_contracts.job.less_off') }} @if ($runs && ($panel ?? false)){{ __('service_contracts.job.less_provider') }}@endif</p>@endif
    </section>
@endif
