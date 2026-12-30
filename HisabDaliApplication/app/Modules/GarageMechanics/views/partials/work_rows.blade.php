{{-- M84.04 Works of a month with what each gave. Needs $rows (GarageCommission with job.vehicle, rule, entry), $more. Optional: $links (to the job card). Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $links = ($links ?? false) && \Illuminate\Support\Facades\Route::has('panel.garage_jobs.show') && \App\Support\Access\Access::allows('service.garage.job.view'); @endphp
<ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">
    @foreach ($rows as $c)
        <li class="flex items-start justify-between gap-3 px-4 py-2.5">
            <span class="min-w-0"><span class="block font-medium">{{ $c->words }}@if ($c->share_all > $c->share) <span class="font-normal text-gray-600">({{ __('garage_commission.share_of', ['share' => Display::digits((string) $c->share), 'all' => Display::digits((string) $c->share_all)]) }})</span>@endif</span>
                <span class="block text-gray-600">{{ Display::date($c->bill_on) }} · @if ($links)<a href="{{ route('panel.garage_jobs.show', $c->job_id) }}" class="underline decoration-gray-300">{{ __('garage_commission.job', ['n' => Display::digits((string) $c->job?->serial)]) }}</a>@else{{ __('garage_commission.job', ['n' => Display::digits((string) $c->job?->serial)]) }}@endif @if ($c->job?->vehicle) · {{ $c->job->vehicle->label() }}@endif</span>
                <span class="block text-gray-500">{{ $c->free ? __('garage_commission.free') : __('garage_commission.labour_is', ['sum' => Money::show($c->base_paisa - $c->back_base_paisa)]) }}@if ($c->rule) · {{ $c->rule->text() }}@endif</span></span>
            <span class="shrink-0 text-right">@if ($c->amount_paisa === null)<span class="text-amber-900">{{ __('garage_commission.no_rule') }}</span>@else<span class="block font-semibold tabular-nums">{{ Money::show($c->amount_paisa - $c->back_paisa) }}</span>
                @if ($c->back_paisa > 0)<span class="block text-xs text-amber-900">{{ __('garage_commission.back.off', ['sum' => Money::show($c->back_paisa)]) }}</span>@endif
                @if ($c->amount_paisa > 0)<span class="block text-xs text-gray-600">{{ __('garage_commission.state.'.(! $c->books ? 'loose' : ($c->entry?->run_id !== null ? 'reckoned' : 'ready'))) }}</span>@endif @endif</span>
        </li>
    @endforeach
</ul>
@if ($more > 0)<p class="help">{{ __('garage_commission.more', ['n' => Display::number($more)]) }}</p>@endif
