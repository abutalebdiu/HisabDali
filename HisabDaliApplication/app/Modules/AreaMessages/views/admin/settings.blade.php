{{-- M22.05 The rules of messages to a place (/admin/area_messages/settings). Needs $settings, $cost. Added by hand (batch 18). --}}
@php use App\Modules\AreaMessages\Support\AreaSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.area_message.approve'); @endphp
<x-layouts.admin :title="__('area_messages.settings.title')">
    @include('area_messages::partials.nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('area_messages.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('area_messages.settings.intro') }} {{ __('area_messages.settings.cost', ['amount' => Display::number(number_format($cost / 10000, 4, '.', ''))]) }}</p>
    <form method="POST" action="{{ route('admin.area_messages.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (AreaSettings::SWITCHES as $key)
            <x-form.checkbox :name="$key" :label="__('area_messages.settings.fields.'.$key)" :help="__('area_messages.settings.help.'.$key)" :checked="(bool) $settings[$key]" :disabled="! $may" />
        @endforeach
        @foreach (array_keys(AreaSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="__('area_messages.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('area_messages.settings.only') }}</p>@endif</div>
    </form>
</x-layouts.admin>
