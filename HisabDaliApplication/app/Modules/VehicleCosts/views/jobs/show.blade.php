{{-- M37.05 One repair: what it took, how it was paid, its papers, taking it back. Needs $job, $mayUndo, $kindName (label of the vehicle). Added by hand (batch 24). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\VehicleCosts\Models\VehicleJobLine; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Access\Access; use App\Support\Display;
    $bill = $job->expenseVoucher;
@endphp
<x-layouts.panel :title="$job->title">
    <a href="{{ route('panel.vehicle_costs.vehicle', ['vehicle' => $job->asset, 'month' => $job->done_on->format('Y-m')]) }}" class="btn-link !px-0">← {{ $kindName }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $job->title }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($job->done_on), $job->value !== null ? __('vehicle_costs.job.km', ['value' => Display::quantity($job->value)]) : null, $job->party?->name, $job->creator ? __('vehicle_costs.job.by', ['name' => $job->creator->name]) : null])) }}</p>
    @if ($job->isUndone())<p class="card mb-4 text-sm text-red-700" role="status">{{ __('vehicle_costs.job.undone', ['day' => Display::date($job->undone_at->setTimezone('Asia/Dhaka')), 'name' => $job->undoer?->name ?? '', 'reason' => $job->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl" aria-labelledby="job-lines">
        <h2 id="job-lines" class="font-semibold">{{ __('vehicle_costs.job.lines') }}</h2>
        @if ($job->lines->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('vehicle_costs.job.no_lines') }}</p>
        @else
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($job->lines as $line)
                    <li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $line->kind === VehicleJobLine::LABOUR ? __('vehicle_costs.labour') : $line->name }}@if ($line->qty !== null) × {{ Display::quantity($line->qty) }}@if ($line->item) {{ $line->item->unitSymbol() }}@endif @endif @if ($line->kind === VehicleJobLine::STOCK)<span class="text-xs text-gray-500">({{ __('vehicle_costs.from_stock') }})</span>@endif</span><span class="shrink-0">{{ Money::show($line->amount_paisa) }}</span></li>
                @endforeach
                <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('vehicle_costs.job.total') }}</span><span @class(['line-through' => $job->isUndone()])>{{ Money::show($job->total()) }}</span></li>
                @if ($bill && ! $job->isUndone())
                    <li class="flex justify-between gap-3 py-2"><span>{{ __('vehicle_costs.job.paid') }}</span><span>{{ Money::show((int) $bill->paid_paisa) }}</span></li>
                    @if ($bill->duePaisa() > 0)<li class="flex justify-between gap-3 py-2 text-amber-800"><span>{{ __('vehicle_costs.job.due') }}</span><span>{{ Money::show($bill->duePaisa()) }}</span></li>@endif
                @endif
            </ul>
        @endif
        @if ($job->note)<p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $job->note }}</p>@endif
        @if ($job->serviceLog)<p class="mt-2 text-sm">@if (Access::allows('core.asset.service.view'))<a href="{{ route('panel.asset_services.show', $job->serviceLog->asset_service_id) }}" class="btn-link !px-0">{{ __('vehicle_costs.job.service', ['name' => $job->serviceLog->service->name]) }}</a>@else{{ __('vehicle_costs.job.service', ['name' => $job->serviceLog->service->name]) }}@endif</p>@endif
        <p class="mt-2 flex flex-wrap gap-x-4 text-sm">
            @if ($job->document && Access::allows('core.document.document.view'))<a href="{{ route('panel.documents.show', $job->document) }}" class="btn-link !px-0">{{ __('vehicle_costs.job.bill') }}</a>@endif
            @foreach (array_filter([$job->expenseVoucher, $job->partsVoucher]) as $voucher)@if (VoucherAccess::canView($voucher->voucher_type))<a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-link !px-0">{{ __('vehicle_costs.job.voucher', ['number' => $voucher->number]) }}</a>@endif @endforeach
        </p>
    </section>
    @if ($mayUndo)
        <details class="card max-w-2xl" @if ($errors->any() || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('vehicle_costs.job.undo') }}</summary>
            <form method="POST" action="{{ route('panel.vehicle_costs.jobs.undo', $job) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('vehicle_costs.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__('vehicle_costs.help.undo')" />
                <button type="submit" class="btn-danger">{{ __('vehicle_costs.job.undo') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
