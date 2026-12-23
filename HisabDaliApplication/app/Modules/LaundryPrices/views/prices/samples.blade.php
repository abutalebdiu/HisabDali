{{-- M43.02 Names to start from, without prices. Needs $lists. Added by hand (batch 27). --}}
@php use App\Modules\Items\Models\Item; $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('laundry_prices.samples.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_prices.samples.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_prices.samples.intro') }}</p>
    @error('samples')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.laundry_prices.samples.take') }}" class="max-w-3xl space-y-4">
        @csrf
        @foreach ($lists as $name => $list)
            <fieldset class="card"><legend class="float-left mb-2 w-full font-semibold">{{ __('laundry_prices.nav.'.$name) }}</legend>
                <div class="clear-both grid gap-2 sm:grid-cols-2">
                    @foreach ($list['rows'] as $key => $row)
                        @php $there = isset($list['have'][$key]) || isset($list['have'][Item::normalizeName($row['bn'])]); @endphp
                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="checkbox" name="{{ $name }}[]" value="{{ $key }}" @checked(! $there && ! $errors->any()) @disabled($there) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> <span>{{ $en ? $row['en'] : $row['bn'] }}@if ($there) <span class="text-sm text-gray-500">({{ __('laundry_prices.samples.have') }})</span>@endif</span></label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('laundry_prices.samples.take') }}</button><a href="{{ route('panel.laundry_prices.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
