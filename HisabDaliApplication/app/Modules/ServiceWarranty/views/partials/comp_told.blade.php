{{-- M81.13 On the page of a complaint for the buyer or the provider: the sum HisabDali decided, and whether it was handed over. Needs $complaint, $side. Added by hand (batch 24). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceWarranty\Models\ServiceCompensation as Row;
    $compRows = $complaint->isService() ? Row::query()->where('complaint_id', $complaint->getKey())->orderBy('decided_at')->get() : collect();
@endphp
@foreach ($compRows as $row)
    @php $key = $row->state === 'cancelled' ? 'cancelled' : $side.'_'.$row->state.($side === 'provider' && $row->state === 'paid' ? '_'.$row->paid_from : ''); @endphp
    <section @class(['rounded-2xl border p-5 text-sm shadow-sm', 'border-indigo-200 bg-indigo-50 text-indigo-950' => $row->state !== 'cancelled', 'border-gray-200 bg-white text-gray-700' => $row->state === 'cancelled'])>
        <h2 class="font-semibold">{{ __('service_warranty.comp.title') }}</h2>
        <p class="mt-1">{{ __('service_warranty.comp.'.$key, ['amount' => Money::show($row->amount_paisa), 'time' => W::time($row->paid_at), 'method' => $row->method ? __('service_warranty.comp.methods.'.$row->method) : '', 'reference' => (string) $row->reference, 'why' => (string) $row->cancel_why]) }}</p>
        <p class="mt-1 break-words">{{ $row->reason }}</p>
    </section>
@endforeach
