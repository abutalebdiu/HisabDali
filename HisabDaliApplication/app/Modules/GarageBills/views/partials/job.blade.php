{{-- M84.03 The money of a job on its card: sums, the bill, parts from outside (GarageJobs includes this). Reads what it needs from $job itself; shows nothing without bill.record. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageBills\Support\JobMoney; use App\Modules\GarageBills\Support\OutsideParts; use App\Modules\GarageJobs\Models\GarageJob; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $mayBill = Access::allows('service.garage.bill.record');
@endphp
@if ($mayBill)
    @php $sums = JobMoney::figures($job); $bill = JobMoney::standing($job); $brought = OutsideParts::of($job); $noCost = JobMoney::lines($job)->where('kind', 'outside')->whereNotIn('id', $brought->filter(fn ($p) => $p->stands())->pluck('job_line_id')); $seesCost = Access::allows('service.garage.report.view'); @endphp
    <section class="card" id="money"><h2 class="font-semibold">{{ __('garage_bills.job.title') }}</h2>
        <p class="mt-1 flex justify-between gap-3"><span>{{ __($sums['billed'] ? 'garage_bills.job.bill' : 'garage_bills.job.estimate') }}</span><span>{{ Money::show($sums['total']) }}</span></p>
        @if ($sums['paid'] > 0)<p class="flex justify-between gap-3"><span>{{ __('garage_bills.money.free') }}</span><span>{{ Money::show($sums['paid']) }}</span></p>@endif
        @if ($sums['billed'] && $sums['due'] > 0)<p class="flex justify-between gap-3 font-semibold text-rose-700"><span>{{ __('garage_bills.show.due') }}</span><span>{{ Money::show($sums['due']) }}</span></p>@endif
        <div class="mt-3 flex flex-wrap gap-2">
            @if ($bill)<a href="{{ route('panel.garage_bills.show', $bill) }}" class="btn-primary">{{ __('garage_bills.job.show_bill') }}</a>
            @elseif ($job->step === GarageJob::READY)<a href="{{ route('panel.garage_bills.create', $job) }}" class="btn-primary !py-3">{{ __('garage_bills.new') }}</a>
            @elseif ($job->isOpen())<a href="{{ route('panel.garage_bills.draft', $job) }}" class="btn-secondary">{{ __('garage_bills.form.draft') }}</a>@endif
            @if ($job->isOpen() || $sums['free'] > 0 || $sums['due'] > 0 && $sums['billed'])<a href="{{ route('panel.garage_bills.money', $job) }}" class="btn-secondary">{{ __('garage_bills.job.money') }}</a>@endif
            @if ($job->isOpen() && ! $bill)<a href="{{ route('panel.garage_outside.create', ['job' => $job->getKey()]) }}" class="btn-secondary">{{ __('garage_bills.job.outside') }}</a>@endif
        </div>
        @foreach ($noCost as $line)<p class="mt-2 flex justify-between gap-3 text-sm text-amber-900"><span>{{ __('garage_bills.job.no_cost', ['name' => $line->name]) }}</span><a href="{{ route('panel.garage_outside.create', ['job' => $job->getKey(), 'line' => $line->getKey()]) }}" class="btn-link shrink-0 !px-0">{{ __('garage_bills.job.write_cost') }}</a></p>@endforeach
        @if ($brought->isNotEmpty())<h3 class="mt-3 text-sm font-semibold">{{ __('garage_bills.job.parts') }}</h3><ul class="divide-y divide-gray-100 text-sm">@foreach ($brought as $part)<li @class(['flex justify-between gap-3 py-2', 'text-gray-500' => ! $part->stands()])><span>{{ $part->name }} × {{ $part->qtyText() }}<span class="block text-gray-600">{{ $part->shopName() !== '' ? $part->shopName().' · ' : '' }}{{ Display::date($part->day) }} · {{ __('garage_bills.outside.'.(! $part->stands() ? 'undone' : ($part->account_id === null ? 'owed' : 'paid'))) }}</span></span><span class="shrink-0 text-right">@if ($seesCost)<span class="block">{{ __('garage_bills.outside.cost', ['sum' => Money::show($part->cost_paisa)]) }}</span>@endif @if ($part->stands())<a href="{{ route('panel.garage_outside.edit', $part) }}" class="btn-link !px-0">{{ __('garage_bills.outside.open') }}</a>@endif</span></li>@endforeach</ul>@endif
    </section>
@endif
