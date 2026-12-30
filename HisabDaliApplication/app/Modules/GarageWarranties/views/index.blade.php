{{-- M84.05 Warranties that run and those that are over (/panel/garage_warranties). Needs $rows, $tab, $search, $meters (vehicle id => km, day). Added by hand (batch 47). --}}
@php use App\Modules\GarageWarranties\Controllers\GarageWarrantyController; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Facades\Route; $mayJob = Access::allows('service.garage.job.view') && Route::has('panel.garage_jobs.show'); $mayNew = $tab === 'running' && Access::allows(GarageWarrantyController::FREE) && Route::has('panel.garage_jobs.create'); @endphp
<x-layouts.panel :title="__('garage_warranties.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('garage_warranties.title') }}</h1>
    @include('garage_reminders::partials.nav', ['at' => 'warranties'])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('garage_warranties.intro') }}</p>
    <form method="GET" action="{{ route('panel.garage_warranties.index') }}" class="mb-3 flex max-w-xl gap-2" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><input type="search" name="q" value="{{ $search }}" maxlength="80" class="input" placeholder="{{ __('garage_warranties.search') }}" aria-label="{{ __('garage_warranties.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    <p class="mb-3 flex flex-wrap gap-4 text-sm">@foreach (GarageWarrantyController::TABS as $one)<a href="{{ route('panel.garage_warranties.index', ['tab' => $one] + ($search === '' ? [] : ['q' => $search])) }}" @class(['py-1', 'font-semibold' => $one === $tab, 'underline' => $one !== $tab])>{{ __('garage_warranties.tabs.'.$one) }}</a>@endforeach</p>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('garage_warranties.none.'.($search === '' ? $tab : 'found')) }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !py-1">
            @foreach ($rows as $row)
                @php $meter = $meters[(string) $row->vehicle_id] ?? null; @endphp
                <li class="py-3 text-sm">
                    <p class="font-medium">{{ $row->vehicle->label() }} <span class="font-normal text-gray-600">· {{ $row->job->party?->name }}</span></p>
                    <p>{{ $row->workText() }}: {{ $row->untilText() }}</p>
                    <p class="text-gray-600">{{ $row->coversText() }}@if ($row->words) · {{ $row->words }}@endif · {{ __('garage_warranties.from', ['day' => Display::date($row->starts_on)]) }}</p>
                    @if ($row->until_km !== null)<p class="text-gray-600">{{ $meter === null ? __('garage_warranties.km_unknown') : __('garage_warranties.meter', ['km' => Display::quantity($meter['km'])]) }}</p>@endif
                    <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                        @if ($mayJob)<a href="{{ route('panel.garage_jobs.show', $row->job_id) }}" class="btn-link !px-0">{{ __('garage_warranties.job', ['n' => $row->job->number()]) }}</a>@else<span class="text-gray-600">{{ __('garage_warranties.job', ['n' => $row->job->number()]) }}</span>@endif
                        @if ($mayNew && $row->job->state === 'delivered')<a href="{{ route('panel.garage_jobs.create', ['again' => $row->job_id]) }}" class="btn-link !px-0">{{ __('garage_warranties.again') }}</a>@endif
                        @allowed('service.garage.reminder.manage')<a href="{{ route('panel.garage_warranties.edit', $row->bill_id) }}" class="btn-link !px-0">{{ __('garage_warranties.change') }}</a>@endallowed
                    </p>
                </li>
            @endforeach
        </ul>
        <div class="mt-4 max-w-3xl">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
