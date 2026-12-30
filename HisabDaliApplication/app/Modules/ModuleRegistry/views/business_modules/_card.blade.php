{{-- One module with its switch. Needs $code, $module (BusinessModules::state), $may, $direct, $names, $business. Added by hand (batch 49). --}}
@php use App\Modules\ModuleRegistry\Support\ModuleCatalog; $byType = 'business_modules.about_type.'.$business->type.'.'.$code; $about = Lang::has($byType) ? $byType : 'business_modules.about.'.$code; @endphp
<section class="card mb-3 max-w-3xl" aria-labelledby="module-{{ $code }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 flex-1 text-sm">
            <h3 id="module-{{ $code }}" class="text-base font-semibold">{{ ModuleCatalog::name($code) }} <span @class(['ml-1 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-100 text-emerald-800' => $module['on'], 'bg-gray-100 text-gray-600' => ! $module['on']])>{{ __('business_modules.'.($module['on'] ? 'is_on' : 'is_off')) }}</span></h3>
            <p class="mt-1 text-gray-600">{{ Lang::has($about) ? __($about) : '' }}</p>
            @if ($code === 'M15')<p class="mt-1 text-gray-600">{{ __('business_modules.brings.M15') }}</p>@endif
            @if ($code === 'M36')<p class="mt-1 text-gray-600">{{ __('business_modules.brings.M36') }}</p>@endif
            @if ($module['price'])<p class="mt-1 text-amber-900">{{ __('business_modules.price_'.($module['on'] ? 'on' : 'off'), ['price' => \App\Modules\Ledger\Support\Money::show($module['price'])]) }}</p>@endif
            @if ($module['off_reason'] === 'rollout_removed')<p class="mt-1 text-amber-900">{{ __('business_modules.rollout_removed') }}</p>@endif
            @if ($module['part_open'])<p class="mt-1">{{ __('business_modules.part_open', ['modules' => $names($module['part_open'])]) }}</p>@endif
            @if (! $module['on'] && $module['ai_missing'])<p class="mt-1 text-amber-900">{{ __('business_modules.ai') }}</p>
            @elseif (! $module['on'] && $module['blocked'])<p class="mt-1 text-amber-900">{{ __('business_modules.blocked', ['name' => ModuleCatalog::name($code), 'modules' => $names($module['blocked'])]) }}</p>
            @elseif (! $module['on'] && $module['needs'])<p class="mt-1">{{ __('business_modules.with', ['modules' => $names($module['needs'])]) }}</p>
            @elseif ($module['on'] && $module['needed_by'])<p class="mt-1 text-gray-600">{{ __('business_modules.needed', ['name' => ModuleCatalog::name($code), 'modules' => $names($module['needed_by'])]) }}</p>
            @elseif ($module['on'] && $module['held'])<p class="mt-1 text-amber-900">{{ __('business_modules.held.'.$code, ['count' => \App\Support\Display::number($module['held'])]) }}</p>@endif
            @if ($module['on'])@include('module_registry::business_modules._links')@endif
        </div>
        @if ($may && ($module['on'] ? ! $module['needed_by'] && ! $module['held'] : ! $module['blocked'] && ! $module['ai_missing']))
            @if ($direct)
                <form method="POST" action="{{ route('panel.modules.update', $code) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="on" value="1">
                    <input type="hidden" name="version" value="{{ $business->config_version }}">
                    <button type="submit" class="btn-primary h-11">{{ __('business_modules.turn_on') }}</button>
                </form>
            @else
                <a href="{{ route('panel.modules.ask', $code) }}" class="{{ $module['on'] ? 'btn-secondary' : 'btn-primary' }} h-11">{{ __('business_modules.'.($module['on'] ? 'turn_off' : 'turn_on')) }}</a>
            @endif
        @endif
    </div>
</section>
