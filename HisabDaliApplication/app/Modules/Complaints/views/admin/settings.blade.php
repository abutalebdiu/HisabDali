{{-- M20.01 The time limits of complaints (/admin/complaints/settings). Needs $settings, $defaults. Added by hand (batch 15). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('complaint.settings.title')">
    <a href="{{ route('admin.complaints.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('complaint.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('complaint.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('complaint.settings.intro') }}</p>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('complaint_service.settings_note') }} @if (Access::allows('admin.service.view'))<a href="{{ route('admin.services.settings') }}" class="text-indigo-700 hover:underline">{{ __('complaint_service.settings_link') }}</a>@endif</p>
    <form method="POST" action="{{ route('admin.complaints.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (__('complaint.settings.fields') as $key => $label)
            <x-form.number :name="$key" :label="$label" :value="$settings[$key]" :decimals="0" :help="__('complaint.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('complaint.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
