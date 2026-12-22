{{-- M18.07 After how many days money with a carrier is late (/admin/cod_remits/settings). Needs $settings, $defaults. Added by hand (batch 16). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('cod_remit.settings.title')">
    <a href="{{ route('admin.cod_remits.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('cod_remit.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('cod_remit.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('cod_remit.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.cod_remits.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (__('cod_remit.settings.fields') as $key => $label)
            <x-form.number :name="$key" :label="$label" :value="$settings[$key]" :decimals="0" :help="__('cod_remit.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('cod_remit.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
