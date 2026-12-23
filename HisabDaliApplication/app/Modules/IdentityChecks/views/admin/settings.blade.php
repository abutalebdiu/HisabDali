{{-- M80.13 The switch, the tries and how long things are kept (/admin/identity_checks/settings). Needs $settings, $defaults. Added by hand (batch 22). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('identity_checks.settings.title')">
    <a href="{{ route('admin.identity_checks.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('identity_checks.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('identity_checks.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('identity_checks.settings.intro') }} @allowed('admin.ad.view')<a href="{{ route('admin.ads.settings') }}#days" class="text-indigo-700 hover:underline">{{ __('identity_checks.settings.lift') }}</a>@endallowed</p>
    <form method="POST" action="{{ route('admin.identity_checks.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <div class="sm:col-span-2"><x-form.checkbox name="open" :label="__('identity_checks.settings.fields.open')" :checked="(bool) $settings['open']" :disabled="! $may" /></div>
        @foreach ($settings as $key => $value)
            @continue($key === 'open')
            <x-form.number :name="$key" :label="__('identity_checks.settings.fields.'.$key)" :value="$value" :decimals="0" :help="__('identity_checks.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('identity_checks.settings.only') }}</p>@endif</div>
    </form>
</x-layouts.admin>
