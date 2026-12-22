{{-- M35.01 Stickers on an A4 page (/admin/qr_codes/settings). Needs $settings, $defaults, $layouts. Added by hand (batch 18). --}}
@php use App\Modules\QrCodes\Support\QrSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); @endphp
<x-layouts.admin :title="__('qr_codes.settings.title')">
    <a href="{{ route('admin.qr_codes.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('qr_codes.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ __('qr_codes.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_codes.settings.intro') }}</p>
    <form method="POST" action="{{ route('admin.qr_codes.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (array_keys(QrSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="__('qr_codes.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('qr_codes.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('qr_codes.settings.only_super') }}</p>@endif</div>
    </form>
    <ul class="mt-4 max-w-3xl list-disc ps-5 text-sm text-gray-600">
        @foreach ($layouts as $size => $l)
            <li>{{ __('qr_codes.settings.now', ['size' => __('qr_codes.print.sizes.'.$size), 'count' => Display::number($l['per_page']), 'width' => Display::number($l['width']), 'height' => Display::number($l['height']), 'side' => Display::number($l['side'])]) }}</li>
        @endforeach
    </ul>
</x-layouts.admin>
