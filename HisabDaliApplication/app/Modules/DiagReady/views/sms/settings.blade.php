{{-- M77.05 The rules of the SMS "your papers are ready"; all off at the start. Needs $settings, $open (gate), $balance. Added by hand (batch 45). --}}
@php use App\Modules\DiagReady\Support\ReadySettings; use App\Support\Display; $w = fn (string $k, array $v = []) => __('diag_ready.settings.'.$k, $v); $f = fn (string $k) => __('diag_ready.fields.'.$k); @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.diag_ready.index') }}" class="btn-link !px-0">← {{ __('diag_ready.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @unless ($open)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('shut') }}</p>@endunless
    <form method="POST" action="{{ route('panel.diag_ready.settings.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <p class="text-sm">{{ $w('balance', ['n' => Display::number($balance)]) }}</p>
        <x-form.text name="sms_name" :label="$f('sms_name')" :value="$settings['sms_name']" :help="$w('name_help')" :maxlength="ReadySettings::get('sms_name_max')" />
        <x-form.text name="hours" :label="$f('hours')" :value="$settings['hours']" :help="$w('hours_help')" :maxlength="ReadySettings::get('hours_max')" />
        <x-form.checkbox name="sms" :label="$w('sms')" :checked="$settings['sms']" :help="$w('sms_help')" />
        <x-form.select name="again" :label="$f('again')" :options="$w('again')" :value="$settings['again']" :help="$w('again_help')" />
        <x-form.checkbox name="owed" :label="$w('owed')" :checked="$settings['owed']" :help="$w('owed_help')" />
        <p class="text-sm text-gray-600">{{ $w('look') }} {{ $settings['sms_name'] ? $settings['sms_name'].': ' : '' }}{{ __('diag_ready.sms.ready', ['n' => Display::number(123)]) }}@if ($settings['hours']) {{ __('diag_ready.sms.hours', ['hours' => $settings['hours']]) }}@endif @if ($settings['owed']) {{ __('diag_ready.sms.owed') }}@endif</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
