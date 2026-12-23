{{-- M35.04 The limits of writing from a QR page (/admin/qr_messages/settings). Needs $settings, $defaults. Added by hand (batch 23). --}}
@php use App\Modules\QrMessages\Support\QrMessageSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('qr_messages.settings.title')">
    <a href="{{ route('admin.qr_messages.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('qr_messages.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('qr_messages.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_messages.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.qr_messages.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <div class="sm:col-span-2"><x-form.checkbox name="enabled" :label="__('qr_messages.settings.fields.enabled')" :checked="$settings['enabled']" :disabled="! $may" /></div>
        @foreach (array_keys(QrMessageSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="__('qr_messages.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('qr_messages.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('qr_messages.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
