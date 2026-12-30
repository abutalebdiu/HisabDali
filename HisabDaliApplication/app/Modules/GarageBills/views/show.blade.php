{{-- M84.03 One bill: the lines, the money, the return of the vehicle, papers, taking it back. Needs what GarageBillController::show gives. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageJobs\Models\GarageJob; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display;
    $row = 'flex justify-between gap-3'; $manage = Access::allows('service.garage.bill.manage'); $stands = $bill->stands();
@endphp
<x-layouts.panel :title="__('garage_bills.one', ['n' => $job->number()])">
    @include('garage_bills::partials.head', ['heading' => __('garage_bills.one', ['n' => $job->number()])])
    <div class="max-w-2xl space-y-4">
        @unless ($stands)<p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-800">{{ __('garage_bills.show.gone') }}</p>@endunless
        <div class="flex flex-wrap gap-2"><a href="{{ route('panel.garage_bills.paper', $bill) }}" class="btn-primary">{{ __('garage_bills.show.paper') }}</a>
            @if ($bill->voucher && Access::allows('core.sales.sale.view'))<a href="{{ route('panel.sales.show', $bill->voucher) }}" class="btn-secondary">{{ __('garage_bills.show.memo') }}</a>@endif</div>
        <section class="card space-y-1">
            @foreach ($bill->lines->groupBy('kind') as $kind => $lines)<h2 class="pt-1 text-sm font-semibold text-gray-600">{{ __('garage_bills.kinds.'.$kind) }}</h2>
                @foreach ($lines as $line)<p class="{{ $row }}"><span>{{ $line->name }}@if (Num::parse((string) $line->qty, Num::QTY) !== 1000) × {{ $line->qtyText() }}@endif</span><span class="shrink-0">{{ $line->free ? __('garage_bills.show.free') : Money::show(Num::mulDiv(Num::parse((string) $line->qty, Num::QTY), $line->rate_paisa, 1000)) }}</span></p>@endforeach @endforeach
            @if ($sums['discount'] > 0)<p class="{{ $row }} border-t border-gray-100 pt-1"><span>{{ __('garage_bills.show.discount') }}</span><span>- {{ Money::show($sums['discount']) }}</span></p>@endif
            @if ($sums['vat'] > 0)<p class="{{ $row }}"><span>{{ __('garage_bills.show.vat') }}</span><span>{{ Money::show($sums['vat']) }}</span></p>@endif
            <p class="{{ $row }} border-t border-gray-100 pt-1 text-lg font-semibold"><span>{{ __('garage_bills.show.total') }}</span><span>{{ Money::show($sums['total']) }}</span></p>
            @if ($stands)@if ($money['total'] !== $sums['total'])<p class="{{ $row }}"><span>{{ __('garage_bills.show.returned') }}</span><span>{{ Money::show($money['total']) }}</span></p>@endif
                <p class="{{ $row }}"><span>{{ __('garage_bills.show.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p>
                @if ($money['due'] > 0 || $money['over'] > 0)<p @class([$row, 'font-semibold', 'text-rose-700' => $money['due'] > 0])><span>{{ __($money['due'] > 0 ? 'garage_bills.show.due' : 'garage_bills.show.over') }}</span><span>{{ Money::show($money['due'] > 0 ? $money['due'] : $money['over']) }}</span></p>@endif @endif
        </section>
        @if ($stands && $money['due'] > 0)@include('garage_bills::partials.pay', ['title' => __('garage_bills.show.pay'), 'button' => __('garage_bills.show.pay_save'), 'sum' => $money['due'], 'help' => null])@endif
        @if ($stands && $job->step === GarageJob::READY)
            <form method="POST" action="{{ route('panel.garage_bills.deliver', $bill) }}" class="card" novalidate>@csrf<h2 class="font-semibold">{{ __('garage_bills.show.deliver') }}</h2>
                @if ($money['due'] > 0)<p class="mt-1 text-sm text-amber-900">{{ __('garage_bills.show.deliver_due', ['sum' => Money::show($money['due'])]) }}</p>@endif
                <div class="mt-2"><x-form.text name="taken_by" :label="__('garage_bills.fields.taken_by')" maxlength="60" /></div>@error('form')<p class="error">{{ $message }}</p>@enderror<button type="submit" class="btn-primary mt-3">{{ __('garage_bills.show.deliver_save') }}</button></form>
        @elseif ($job->step === GarageJob::DELIVERED)<p class="card">{{ __('garage_bills.show.delivered', ['day' => Display::date($job->delivered_on)]) }}@if ($job->taken_by) · {{ __('garage_bills.show.by', ['name' => $job->taken_by]) }}@endif</p>@endif
        @includeWhen($stands, 'garage_mechanics::partials.hands', ['job' => $job])
        @if ($warranty !== [])<section class="card text-sm"><h2 class="font-semibold">{{ __('garage_bills.show.warranty') }}</h2>@foreach ($warranty as $words)<p class="mt-1">{{ $words }}</p>@endforeach</section>@endif
        @if ($next !== [])<section class="card text-sm"><h2 class="font-semibold">{{ __('garage_bills.show.next') }}</h2>@foreach ($next as $words)<p class="mt-1">{{ $words }}</p>@endforeach</section>@endif
        @if ($stands && Route::has('panel.garage_warranties.edit') && Access::allows('service.garage.reminder.manage'))<p class="text-sm"><a href="{{ route('panel.garage_warranties.edit', $bill) }}" class="btn-link !px-0">{{ __('garage_bills.show.cover') }}</a></p>@endif
        @include('garage_bills::partials.papers')
        @if ($stands && $manage && $money['over'] > 0)@include('garage_bills::partials.back', ['left' => $money['over']])@endif
        @if ($stands && $manage)<details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-rose-700">{{ __('garage_bills.show.undo') }}</summary>
            <form method="POST" action="{{ route('panel.garage_bills.undo', $bill) }}" class="mt-2" novalidate>@csrf<p class="mb-2 text-sm text-gray-600">{{ __('garage_bills.show.undo_help') }}</p><x-form.text name="reason" :label="__('garage_bills.fields.reason')" maxlength="200" /><button type="submit" class="btn-secondary mt-3">{{ __('garage_bills.show.undo') }}</button></form></details>
            @if ($bill->lines->contains(fn ($l) => $l->kind !== 'labour'))<p class="help">{{ __('garage_bills.show.return') }}</p>@endif @endif
    </div>
</x-layouts.panel>
