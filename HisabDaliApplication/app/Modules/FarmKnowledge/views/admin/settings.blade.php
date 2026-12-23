{{-- M27.03 The rules of the farm knowledge. Needs $settings. Added by hand (batch 25). --}}
@php use App\Support\Access\Access; $may = Access::allows('admin.farm_knowledge.approve'); @endphp
<x-layouts.admin :title="__('farm_knowledge.settings.title')">
    @include('farm_knowledge::admin.nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('farm_knowledge.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('farm_knowledge.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.farm_knowledge.settings.save') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($settings as $key => $value)
                <x-form.number :name="$key" :label="__('farm_knowledge.settings.fields.'.$key)" :value="$value" :decimals="0" :help="$key === 'check_months' ? __('farm_knowledge.settings.help.check_months') : null" :disabled="! $may" required />
            @endforeach
        </div>
        @if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('farm_knowledge.settings.only') }}</p>@endif
    </form>
</x-layouts.admin>
