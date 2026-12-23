{{-- M42.01 Staff of the salon (/panel/salon_services/staff). Needs $staff, $times (of today, of those who work here), $employees (to take over). Added by hand (batch 26). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_services.staff.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_services.staff.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_services.staff.intro') }}</p></div>
        @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.staff.create') }}" class="btn-primary">+ {{ __('salon_services.staff.new') }}</a>@endallowed
    </div>
    @include('salon_services::partials.nav', ['at' => 'staff'])
    @if ($employees->isNotEmpty())
        <section class="card mb-4"><h2 class="font-semibold">{{ __('salon_services.staff.take_title') }}</h2><p class="help mb-2">{{ __('salon_services.staff.take_help') }}</p>
            <ul class="divide-y divide-gray-100">@foreach ($employees as $employee)
                <li class="flex items-center justify-between gap-3 py-2 text-sm"><span>{{ $employee->displayName() }}@if ($employee->post) <span class="text-gray-600">· {{ $employee->post->name }}</span>@endif</span><form method="POST" action="{{ route('panel.salon_services.staff.take', $employee) }}">@csrf<button type="submit" class="btn-secondary">{{ __('salon_services.staff.take') }}</button></form></li>
            @endforeach</ul>
        </section>
    @endif
    @if ($staff->isEmpty())
        <p class="card text-gray-600">{{ __('salon_services.staff.none') }}</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($staff as $one)
                <li class="card !p-4" style="border-left: 6px solid {{ $one->colour }}">
                    @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.staff.edit', $one) }}" class="font-semibold text-emerald-800 hover:underline">{{ $one->name }}</a>@else<span class="font-semibold">{{ $one->name }}</span>@endallowed
                    @if ($one->active)
                        @php $today = $times[(string) $one->getKey()] ?? []; @endphp
                        <p class="mt-1 text-sm">{{ $today === [] ? __('salon_services.staff.off_today') : __('salon_services.staff.today').': '.collect($today)->map(fn ($t) => Display::digits($t['from'].' - '.$t['to']))->implode(', ') }}</p>
                        <p class="text-xs text-gray-600">{{ $one->all_services ? __('salon_services.staff.all_services') : __('salon_services.staff.some_services', ['n' => Display::number($one->services->count())]) }}@if ($one->employee_id) · {{ __('salon_services.staff.employee') }}@endif</p>
                    @else
                        <p class="mt-1 text-sm text-gray-600">{{ __('salon_services.staff.gone') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
