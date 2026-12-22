{{-- M79.01 On a farm worker's page (M07): becomes an employee with one press, or the way to his HR page. Needs $worker. Shows nothing while M79 is off. Added by hand (batch 18). --}}
@if (\App\Modules\Labour\Support\RequireModule::on(['M79']) && \App\Support\Access\Access::allows('hr.employee.view'))
    @php $hrEmployee = \App\Modules\Hr\Models\Employee::query()->where('party_id', $worker->party_id)->first(); @endphp
    @if ($hrEmployee)
        <a href="{{ route('panel.employees.show', $hrEmployee) }}" class="btn-secondary">{{ __('hr.worker.open') }}</a>
    @elseif (! $worker->isArchived())
        @allowed('hr.employee.manage')
            <form method="POST" action="{{ route('panel.employees.take_over', $worker) }}">@csrf<button type="submit" class="btn-secondary" title="{{ __('hr.worker.help') }}">{{ __('hr.worker.take') }}</button></form>
        @endallowed
    @endif
@endif
