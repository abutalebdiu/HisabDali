{{-- Where the owner opens a part that is on, and its settings: those of ModuleSettings and the pages that set its rules already. Needs $code, $may. Added by hand (batch 49). --}}
@php
    $first = config('hisabdali.business.module_first_pages.'.$code);
    $links = [];
    $first && Route::has($first[0]) && App\Support\Access\Access::allows($first[1]) && $links[route($first[0])] = __('business_modules.open');
    if ($may) {
        App\Modules\ModuleRegistry\Support\ModuleSettings::fields($code) && $links[route('panel.modules.settings', $code)] = __('business_modules.settings.link');
        foreach ((array) config('hisabdali.business.module_setting_links.'.$code, []) as $name => $words) {
            Route::has($name) && $links[route($name)] = __('business_modules.links.'.$words);
        }
    }
@endphp
@if ($links)
    <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1">@foreach ($links as $url => $text)<a href="{{ $url }}" class="btn-link !px-0">{{ $text }}</a>@endforeach</p>
@endif
