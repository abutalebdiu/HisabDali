{{-- The owner switches extra parts on and off (/panel/modules). Needs $modules (BusinessModules::offered). Added by hand (batch 18). --}}
@php use App\Modules\ModuleRegistry\Support\ModuleCatalog; $names = fn (array $codes) => implode(', ', array_map(ModuleCatalog::name(...), $codes)); @endphp
<x-layouts.panel :title="__('business_modules.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('business_modules.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('business_modules.intro') }}</p>
    @forelse ($modules as $code => $module)
        <section class="card mb-3 max-w-3xl" aria-labelledby="module-{{ $code }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 id="module-{{ $code }}" class="font-semibold">{{ ModuleCatalog::name($code) }} <span @class(['ml-1 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-100 text-emerald-800' => $module['on'], 'bg-gray-100 text-gray-600' => ! $module['on']])>{{ __('business_modules.'.($module['on'] ? 'is_on' : 'is_off')) }}</span></h2>
                    <p class="mt-1 text-sm text-gray-600">{{ Lang::has('business_modules.about.'.$code) ? __('business_modules.about.'.$code) : '' }}</p>
                    @if (! $module['on'] && $module['blocked'])<p class="mt-1 text-sm text-amber-900">{{ __('business_modules.blocked', ['name' => ModuleCatalog::name($code), 'modules' => $names($module['blocked'])]) }}</p>
                    @elseif (! $module['on'] && $module['needs'])<p class="mt-1 text-sm">{{ __('business_modules.with', ['modules' => $names($module['needs'])]) }}</p>
                    @elseif ($module['on'] && $module['needed_by'])<p class="mt-1 text-sm">{{ __('business_modules.needed', ['name' => ModuleCatalog::name($code), 'modules' => $names($module['needed_by'])]) }}</p>@endif
                </div>
                @if ($module['on'] ? ! $module['needed_by'] : ! $module['blocked'])
                    <form method="POST" action="{{ route('panel.modules.update', $code) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="on" value="{{ $module['on'] ? 0 : 1 }}">
                        <button type="submit" class="{{ $module['on'] ? 'btn-secondary' : 'btn-primary' }}">{{ __('business_modules.'.($module['on'] ? 'turn_off' : 'turn_on')) }}</button>
                    </form>
                @endif
            </div>
        </section>
    @empty
        <p class="card max-w-3xl text-gray-600">{{ __('business_modules.none') }}</p>
    @endforelse
    <p class="help max-w-3xl">{{ __('business_modules.off_help') }}</p>
</x-layouts.panel>
