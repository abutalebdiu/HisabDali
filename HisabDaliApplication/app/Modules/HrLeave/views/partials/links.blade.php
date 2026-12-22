{{-- M79.03 Links between the pages of leave. Needs $at. Added by hand (batch 19). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'title' => 'panel.hr_leave.index', 'calendar.title' => 'panel.hr_leave.calendar', 'balance.title' => 'panel.hr_leave.balances',
        'settings.title' => Access::allows('core.business.settings.update') ? 'panel.hr_leave.settings' : null,
    ]);
@endphp
<div class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm print:hidden">
    @foreach ($links as $key => $route)
        @if ($key === $at)<span class="font-semibold text-gray-900" aria-current="page">{{ __('hr_leave.'.$key) }}</span>@else<a href="{{ route($route) }}" class="btn-link !px-0">{{ __('hr_leave.'.$key) }}</a>@endif
    @endforeach
</div>
