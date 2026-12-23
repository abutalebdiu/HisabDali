{{-- M42.01 Work, hours and days off of a staff member. Needs what _form needs and $offs (from today on). The visits on a day off come from appointments::partials.staff_off (M42.02) when it is there. Added by hand (batch 26). --}}
@php use App\Support\Display; $today = now('Asia/Dhaka')->toDateString(); $title = __('salon_services.staff.edit_title', ['name' => $staff->name]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_services.staff.index') }}" class="btn-link !px-0">← {{ __('salon_services.staff.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <section id="days" class="card mb-4 max-w-3xl">
        <h2 class="font-semibold">{{ __('salon_services.staff.offs_title') }}</h2>
        @if ($staff->employee_id)<p class="help">{{ __('salon_services.staff.offs_leave') }}</p>@endif
        @forelse ($offs as $off)
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 py-2 text-sm">
                <span>{{ $off->from_on->equalTo($off->to_on) ? Display::date($off->from_on) : __('salon_services.staff.offs_span', ['from' => Display::date($off->from_on), 'to' => Display::date($off->to_on)]) }}</span>
                <form method="POST" action="{{ route('panel.salon_services.staff.days.destroy', [$staff, $off]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link">{{ __('salon_services.staff.offs_drop') }}</button></form>
            </div>
            @includeIf('appointments::partials.staff_off', ['staff' => $staff, 'from' => $off->from_on->toDateString(), 'to' => $off->to_on->toDateString()])
        @empty
            <p class="py-2 text-sm text-gray-600">{{ __('salon_services.staff.offs_none') }}</p>
        @endforelse
        <form method="POST" action="{{ route('panel.salon_services.staff.days.store', $staff) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-3" novalidate>
            @csrf
            <x-form.date name="from_on" :label="__('salon_services.fields.from_on')" :min="$today" required />
            <x-form.date name="to_on" :label="__('salon_services.fields.to_on')" :min="$today" />
            <button type="submit" class="btn-secondary">{{ __('salon_services.staff.offs_add') }}</button>
        </form>
    </section>
    <form method="POST" action="{{ route('panel.salon_services.staff.update', $staff) }}" class="max-w-3xl" novalidate>
        @csrf @method('PUT')
        @include('salon_services::staff._form')
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    <section class="card mt-6 max-w-3xl">
        @if ($staff->active)<p class="mb-2 text-sm text-gray-600">{{ __('salon_services.staff.end_help') }}</p>@endif
        <form method="POST" action="{{ route('panel.salon_services.staff.'.($staff->active ? 'off' : 'on'), $staff) }}">@csrf<button type="submit" class="btn-secondary">{{ __($staff->active ? 'salon_services.staff.end' : 'salon_services.staff.again') }}</button></form>
    </section>
</x-layouts.panel>
