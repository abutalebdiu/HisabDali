{{-- M19.05 The switch, limits, fees and rules of the agent service (/admin/delivery_agents/settings). Needs $settings, $defaults, $rules. Added by hand (batch 17). --}}
@php use App\Modules\Agents\Support\AgentSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('agents.settings.title')">
    <a href="{{ route('admin.delivery_agents.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('agents.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('agents.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('agents.settings.intro') }} @if (Access::allows('admin.cod_remit.view'))<a href="{{ route('admin.cod_remits.settings') }}" class="text-indigo-700 hover:underline">{{ __('agents.settings.late_link') }}</a>@endif</p>
    <form method="POST" action="{{ route('admin.delivery_agents.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <div class="sm:col-span-2"><x-form.checkbox name="enabled" :label="__('agents.settings.on')" :checked="(bool) $settings['enabled']" :disabled="! $may" /></div>
        @foreach (AgentSettings::RANGES as $key => $range)
            @continue($key === 'enabled')
            <x-form.number :name="$key" :label="__('agents.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('agents.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        @foreach (AgentSettings::TEXTS as $key)
            <div class="sm:col-span-2"><x-form.textarea :name="$key" :label="__('agents.settings.fields.'.$key)" :value="$rules[$key]" rows="12" :disabled="! $may" required /></div>
        @endforeach
        <p class="help sm:col-span-2">{{ __('agents.settings.rules_help') }}</p>
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('agents.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
