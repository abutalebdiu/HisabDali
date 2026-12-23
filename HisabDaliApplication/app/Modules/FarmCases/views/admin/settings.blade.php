{{-- M27.01, M27.04 The rules of questions to an expert and pictures of crops (/admin/farm_cases/settings). Needs $settings, $defaults, $hasExpert. Added by hand (batch 25). --}}
@php use App\Modules\FarmCases\Support\CaseSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); $fields = __('farm_cases.settings.fields'); @endphp
<x-layouts.admin :title="__('farm_cases.settings.title')">
    <a href="{{ route('admin.farm_cases.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('farm_cases.admin.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold">{{ __('farm_cases.settings.title') }}</h1>
    <form method="POST" action="{{ route('admin.farm_cases.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <div class="sm:col-span-2"><x-form.checkbox name="open" :label="$fields['open']" :checked="$settings['open']" :help="__('farm_cases.settings.'.($hasExpert ? 'open_help' : 'open_none'))" :disabled="! $may" /></div>
        @foreach (array_keys(CaseSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="$fields[$key]" :value="$settings[$key]" :decimals="0" :help="__('farm_cases.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <p class="help sm:col-span-2">{{ __('farm_cases.settings.ai_note') }}</p>
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('complaint.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
