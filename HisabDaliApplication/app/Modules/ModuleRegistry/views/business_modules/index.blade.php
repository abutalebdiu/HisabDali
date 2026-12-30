{{--
    M31.03 The modules of the open business (/panel/modules): what is on, what can be switched on, what stays on by itself.
    Needs $on, $off (BusinessModules::state by code), $fixed (code => reason), $always, $may (the owner, business not suspended),
    $atOnce (codes that need no page before the switch). Added by hand (batch 18, whole in batch 49).
--}}
@php use App\Modules\ModuleRegistry\Support\ModuleCatalog; $names = fn (array $codes) => implode(', ', array_map(ModuleCatalog::name(...), $codes)); @endphp
<x-layouts.panel :title="__('business_modules.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('business_modules.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('business_modules.intro') }}</p>
    @if ($business->status !== 'active')<p class="alert-error max-w-3xl">{{ __('business_modules.suspended') }}</p>
    @elseif (! $may)<p class="mb-4 max-w-3xl rounded-lg bg-slate-100 px-4 py-3 text-sm text-slate-700">{{ __('business_modules.only_owner') }}</p>@endif

    @if (! $on && ! $off)<p class="card max-w-3xl text-gray-600">{{ __('business_modules.none') }}</p>@endif
    @foreach (['on' => $on, 'off' => $off] as $group => $modules)
        @if ($modules)
            <h2 class="mb-2 mt-6 font-semibold">{{ __('business_modules.groups.'.$group) }}</h2>
            @foreach ($modules as $code => $module)
                @include('module_registry::business_modules._card', ['direct' => isset($atOnce[$code])])
            @endforeach
        @endif
    @endforeach
    <p class="help max-w-3xl">{{ __('business_modules.off_help') }}</p>

    <section class="card mt-6 max-w-3xl" aria-labelledby="modules-fixed">
        <h2 id="modules-fixed" class="font-semibold">{{ __('business_modules.groups.fixed') }}</h2>
        <ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($fixed as $code => $why)
                <li class="py-2"><span class="font-medium">{{ ModuleCatalog::name($code) }}</span>: {{ __('business_modules.fixed.'.$why) }}
                    @include('module_registry::business_modules._links', ['code' => $code])</li>
            @endforeach
            <li class="py-2 text-gray-600">{{ __('business_modules.always', ['modules' => $names($always)]) }}</li>
        </ul>
    </section>
</x-layouts.panel>
