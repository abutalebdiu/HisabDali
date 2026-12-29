{{-- M76.02 The last fees of a patient, on his page (ChamberPatients: patient.view, gate open). Needs $patient. Added by hand (batch 44). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@allowed('health.chamber.fee.view')
@php $visitFees = \App\Modules\ChamberFees\Models\ChamberFee::query()->standing()->whereIn('serial_id', $patient->serials()->reorder()->select('id'))->with('serial')->orderByDesc('day')->orderByDesc('number')->limit(10)->get(); @endphp
<section class="card text-sm"><h2 class="mb-1 text-base font-semibold">{{ __('chamber_fees.of_patient.title') }}</h2>
    @if ($visitFees->isEmpty())<p class="text-gray-600">{{ __('chamber_fees.of_patient.none') }}</p>@else
    <ul class="divide-y divide-gray-100">@foreach ($visitFees as $f)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.chamber_fees.receipt', $f) }}" class="hover:underline">{{ $f->serial->plain() }}<span class="block text-gray-600">{{ $f->kindLabel() }}</span></a><span class="tabular-nums">{{ $f->paid_paisa === 0 ? __('chamber_fees.taken.free') : Money::show($f->paid_paisa) }}</span></li>@endforeach</ul>@endif</section>
@endallowed
