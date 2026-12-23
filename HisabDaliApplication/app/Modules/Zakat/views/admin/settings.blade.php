{{-- M13.19 Who confirmed the method of zakat, and how a sheet starts (/admin/zakat/settings). Needs $settings. Added by hand (batch 26). --}}
@php use App\Modules\Zakat\Support\ZakatSettings; use App\Support\Access\Access; $may = Access::allows('admin.settings.update'); $fields = __('zakat.admin.fields'); @endphp
<x-layouts.admin :title="__('zakat.admin.title')">
    <h1 class="mb-1 text-xl font-semibold">{{ __('zakat.admin.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('zakat.admin.intro') }}</p>
    @if (ZakatSettings::checked() === null)<p class="card mb-4 max-w-3xl !border-amber-300 !py-2 text-sm text-amber-800">{{ __('zakat.admin.unchecked') }}</p>@endif
    <form method="POST" action="{{ route('admin.zakat.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <x-form.text name="scholar" :label="$fields['scholar']" :value="$settings['scholar']" :help="__('zakat.admin.scholar_help')" maxlength="150" :disabled="! $may" />
        <x-form.date name="checked_on" :label="$fields['checked_on']" :value="$settings['checked_on']" :disabled="! $may" />
        <div class="sm:col-span-2"><x-form.textarea name="words" :label="$fields['words']" :value="$settings['words']" :help="__('zakat.admin.words_help')" maxlength="600" :disabled="! $may" /></div>
        <div class="sm:col-span-2"><h2 class="font-semibold">{{ __('zakat.admin.start') }}</h2><p class="help">{{ __('zakat.admin.start_help') }}</p></div>
        @foreach (ZakatSettings::CHOICES as $key => $allowed)
            <div>
                <label for="{{ $key }}" class="label">{{ __("zakat.choices.{$key}.label") }}</label>
                <select id="{{ $key }}" name="{{ $key }}" class="input" @disabled(! $may)>@foreach ($allowed as $value)<option value="{{ $value }}" @selected(old($key, $settings[$key]) === $value)>{{ __("zakat.choices.{$key}.options.{$value}") }}</option>@endforeach</select>
                @error($key)<p class="error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <p class="help sm:col-span-2">{{ __('zakat.method.source') }}</p>
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('complaint.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
