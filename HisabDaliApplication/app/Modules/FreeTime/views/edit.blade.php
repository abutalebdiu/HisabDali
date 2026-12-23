{{-- M47.01 Change one entry of hours. Needs $time, $projects, $today. Added by hand (batch 29). --}}
<x-layouts.panel :title="__('free_time.edit_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_time.index', ['week' => $time->on_day->toDateString()]) }}" class="btn-link !px-0">← {{ __('free_time.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('free_time.edit_title') }}</h1><p class="mb-4 text-gray-600">{{ $time->person_name }}</p>
    <form method="POST" action="{{ route('panel.free_time.update', $time) }}" class="card max-w-2xl space-y-3" novalidate>@csrf @method('PUT')@include('free_time::partials.fields', ['picked' => $time->project_id])<button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('ui.save') }}</button></form>
    <form method="POST" action="{{ route('panel.free_time.destroy', $time) }}" class="mt-4" onsubmit="return confirm(@js(__('free_time.remove_sure')))">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('free_time.remove') }}</button></form>
</x-layouts.panel>
