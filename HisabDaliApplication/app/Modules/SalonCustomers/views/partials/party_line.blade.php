{{-- M42.06 From the page of a party to the history in the salon. Needs $party. Added by hand (batch 26). --}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'service.salon') && \App\Support\Access\Access::allows('service.salon.customer.view') && in_array('customer', $party->roleKeys(), true))
    <p class="mt-3 text-sm"><a href="{{ route('panel.salon_customers.show', $party) }}" class="btn-link !px-0">{{ __('salon_customers.title') }}</a></p>
@endif
