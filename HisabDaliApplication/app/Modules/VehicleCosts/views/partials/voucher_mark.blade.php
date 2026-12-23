{{-- M37.05 On the page of a voucher or an expense: the repair it belongs to. Needs $voucher. Added by hand (batch 24). --}}
@php $repairJob = \App\Modules\VehicleCosts\Support\JobKeeper::jobOf($voucher); @endphp
@if ($repairJob)
    <p class="mb-4 text-sm text-gray-700">@allowed('transport.vehicle.cost.view')<a href="{{ route('panel.vehicle_costs.jobs.show', $repairJob) }}" class="btn-link !px-0">{{ __('vehicle_costs.job.of_voucher', ['title' => $repairJob->title]) }}</a>@else{{ __('vehicle_costs.job.of_voucher', ['title' => $repairJob->title]) }}@endallowed</p>
@endif
