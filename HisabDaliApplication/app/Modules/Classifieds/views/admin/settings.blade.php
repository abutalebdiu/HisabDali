{{-- M80.02 The rules and limits of personal ads (/admin/ads/settings). Needs $settings, $defaults. Added by hand (batch 19). --}}
@php use App\Modules\Classifieds\Support\AdSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); $help = __('classifieds.settings.help'); @endphp
<x-layouts.admin :title="__('classifieds.settings.title')">
    @include('classifieds::partials.admin_nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('classifieds.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('classifieds.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.ads.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (__('classifieds.settings.fields') as $key => $label)
            @if (in_array($key, AdSettings::SWITCHES, true))
                <x-form.checkbox :name="$key" :label="$label" :checked="(bool) $settings[$key]" :disabled="! $may" />
            @elseif (in_array($key, AdSettings::WORDS, true))
                <x-form.textarea :name="$key" :label="$label" :value="$settings[$key]" rows="6" maxlength="5000" :help="$help[$key]" :disabled="! $may" />
            @else
                <x-form.number :name="$key" :label="$label" :value="$settings[$key]" :decimals="0" :help="__('classifieds.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
            @endif
        @endforeach
        <div class="sm:col-span-2">
            <p class="mb-3 text-sm text-gray-600">{{ __('classifieds.rules.version', ['version' => Display::number((int) $settings['rules_version']), 'date' => Display::date(AdSettings::rulesOn())]) }} · <a href="{{ route('ads.rules') }}" class="text-indigo-700 hover:underline">{{ __('classifieds.rules.read') }}</a></p>
            @if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('classifieds.settings.only') }}</p>@endif
        </div>
    </form>
</x-layouts.admin>
