{{-- M37.05 One repair as a line of a list. Needs $job with lines and party. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\VehicleCosts\Models\VehicleJobLine; use App\Support\Display; $parts = $job->lines->whereIn('kind', VehicleJobLine::PARTS)->pluck('name')->implode(', '); @endphp
<li @class(['flex items-start justify-between gap-3 py-2.5 text-sm', 'opacity-60' => $job->isUndone()])>
    <div class="min-w-0">
        <a href="{{ route('panel.vehicle_costs.jobs.show', $job) }}" class="font-medium hover:underline">{{ $job->title }}</a>
        <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($job->done_on), $job->party?->name, $parts])) }}</span>
    </div>
    <span @class(['shrink-0 font-medium', 'line-through' => $job->isUndone()])>{{ $job->total() > 0 ? Money::show($job->total()) : __('vehicle_costs.job.free') }}</span>
</li>
