{{-- M81.16 Packages for yearly contracts on the admin's page of a provider, to take one down with a reason. Needs $provider, $may, $own. Added by hand (batch 48). --}}
@php $yearlyPlans = App\Modules\ServicePlans\Models\ServicePlan::query()->withoutGlobalScope('business')->where('service_provider_id', $provider->getKey())->with(['item', 'option'])->orderBy('name')->get(); @endphp
@if ($yearlyPlans->isNotEmpty())
    <section class="card" id="plans">
        <h2 class="mb-2 font-semibold">{{ __('service_contracts.admin.plans') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($yearlyPlans as $plan)
                <li class="py-3">
                    <p class="font-medium">{{ $plan->name }} <span class="font-normal text-gray-500">({{ __('service_plans.options.state.'.$plan->state) }})</span></p>
                    <p class="text-gray-600">{{ $plan->serviceLabel() }} · {{ __('service_contracts.terms.visits_n', ['n' => App\Support\Display::number($plan->visits)]) }} · {{ __('service_contracts.terms.months_n', ['n' => App\Support\Display::number($plan->months)]) }} · {{ App\Modules\Ledger\Support\Money::show($plan->price_paisa) }}</p>
                    @if ($plan->isStopped())<p class="text-amber-800">{{ __('service_contracts.admin.stopped', ['why' => $plan->stopped_why]) }}</p>@endif
                    @if ($may && ! $own)
                        @if ($plan->isStopped())
                            <form method="POST" action="{{ route('admin.service_plans.let_go', $plan->getKey()) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('service_contracts.admin.let_go') }}</button></form>
                        @else
                            <details class="mt-2"><summary class="cursor-pointer text-red-700">{{ __('service_contracts.admin.stop') }}</summary>
                                <form method="POST" action="{{ route('admin.service_plans.stop', $plan->getKey()) }}" class="mt-2 max-w-lg space-y-2" novalidate>@csrf
                                    <x-form.text name="reason" :id="'stop_'.$loop->iteration" :label="__('service_contracts.fields.reason')" :help="__('service_contracts.admin.reason_help')" required maxlength="200" /><button type="submit" class="btn-danger">{{ __('service_contracts.admin.stop') }}</button></form></details>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
