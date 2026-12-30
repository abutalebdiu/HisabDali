{{-- M31.03 Before a switch: what comes along (FR-M31.03-R01) or what goes away, then the button. Needs $business, $module, $turnOn, $rights (ModuleRights::missing). Added by hand (batch 49). --}}
@php
    use App\Modules\ModuleRegistry\Support\ModuleCatalog;
    use App\Support\Display;
    $code = $module['code']; $name = ModuleCatalog::name($code); $note = 'business_modules.off_note.'.$code;
@endphp
<x-layouts.panel :title="__('business_modules.ask.'.($turnOn ? 'on' : 'off'), ['name' => $name])">
    <a href="{{ route('panel.modules.index') }}" class="btn-link !px-0">← {{ __('business_modules.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('business_modules.ask.'.($turnOn ? 'on' : 'off'), ['name' => $name]) }}</h1>
    <form method="POST" action="{{ route('panel.modules.update', $code) }}" class="card max-w-2xl space-y-4 text-sm">
        @csrf
        @method('PUT')
        <input type="hidden" name="on" value="{{ $turnOn ? 1 : 0 }}">
        <input type="hidden" name="version" value="{{ $business->config_version }}">
        @if ($turnOn)
            @if ($module['needs'])
                <div>
                    <p class="font-medium">{{ __('business_modules.ask.with', ['name' => $name]) }}</p>
                    <ul class="mt-1 list-disc pl-5">@foreach ($module['needs'] as $need)<li>{{ ModuleCatalog::name($need) }}</li>@endforeach</ul>
                    <input type="hidden" name="confirm_dependencies" value="1">
                </div>
            @endif
            @if ($module['price'])<p class="font-medium text-amber-900">{{ __('business_modules.price', ['name' => $name, 'price' => \App\Modules\Ledger\Support\Money::show($module['price'])]) }}</p><input type="hidden" name="confirm_dependencies" value="1">@endif
            @if ($code === 'M15')<p>{{ __('business_modules.brings.M15') }}</p><p>{{ __('business_modules.next.M15') }}</p>@endif
            @if (in_array('M36', [$code, ...$module['needs']], true))<p>{{ __('business_modules.brings.M36') }}</p>@endif
            @if ($rights)
                <div>
                    <x-form.checkbox name="rights" :label="__('business_modules.ask.rights')" :help="__('business_modules.ask.rights_help')" />
                    <ul class="mt-1 list-disc pl-12 text-gray-600">@foreach ($rights as $row)<li>{{ $row['role']->optionLabel() }}: {{ __('business_modules.ask.rights_count', ['count' => Display::number(count($row['keys']))]) }}</li>@endforeach</ul>
                </div>
            @endif
        @else
            <p>{{ __('business_modules.ask.hides', ['name' => $name]) }}</p>
            @if (Lang::has($note))<p class="text-amber-900">{{ __($note) }}</p>@endif
        @endif
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary h-11">{{ __('business_modules.ask.'.($turnOn ? ($module['needs'] ? 'yes_all' : 'yes_on') : 'yes_off')) }}</button>
            <a href="{{ route('panel.modules.index') }}" class="btn-secondary h-11">{{ __('business_modules.ask.no') }}</a>
        </div>
    </form>
</x-layouts.panel>
