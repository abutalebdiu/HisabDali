{{-- M42.01 The list to start from: names and minutes, no prices. Needs $groups, $kinds, $have (names in use). Added by hand (batch 26). --}}
@php $picked = \App\Support\TickBox::picked('keys'); $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('salon_services.samples.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_services.index') }}" class="btn-link !px-0">← {{ __('salon_services.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_services.samples.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_services.samples.intro') }}</p>
    <form method="POST" action="{{ route('panel.salon_services.samples.take') }}" class="max-w-4xl">
        @csrf {{ \App\Support\TickBox::mark('keys') }}
        @error('keys')<p class="error mb-3">{{ $message }}</p>@enderror
        @foreach ($groups as $kind => $samples)
            <fieldset class="card mb-3 !p-4"><legend class="float-left mb-2 w-full font-semibold">{{ $kinds[$kind] }}</legend>
                <div class="clear-both grid gap-2 sm:grid-cols-2">
                    @foreach ($samples as $key => $sample)
                        @php $there = isset($have[\App\Modules\Items\Models\Item::normalizeName($sample['bn'])]); @endphp
                        <label @class(['flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm', 'text-gray-500' => $there])><input type="checkbox" name="keys[]" value="{{ $key }}" @checked(in_array((string) $key, $picked, true)) @disabled($there) class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600"> <span>{{ $en ? $sample['en'] : $sample['bn'] }} <span class="block text-xs text-gray-600">{{ \App\Modules\SalonServices\Models\SalonService::minutesShow($sample['minutes']) }}@if ($there) · {{ __('salon_services.samples.have') }}@endif</span></span></label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        <button type="submit" class="btn-primary">{{ __('salon_services.samples.take') }}</button>
    </form>
</x-layouts.panel>
