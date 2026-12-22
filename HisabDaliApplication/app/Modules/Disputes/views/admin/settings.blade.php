{{-- M20.02 The time limits of disputes (/admin/disputes/settings). Needs $settings, $defaults. Added by hand (batch 16). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('dispute.settings.title')">
    <a href="{{ route('admin.disputes.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('dispute.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('dispute.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('dispute.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.disputes.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (__('dispute.settings.fields') as $key => $label)
            <x-form.number :name="$key" :label="$label" :value="$settings[$key]" :decimals="0" :help="__('dispute.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('dispute.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
