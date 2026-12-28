{{-- M64.04 Which company changed its prices? Written by hand (batch 39). Needs $suppliers, $brands, $any. --}}
<x-layouts.panel :title="__('price_changes.add')">
    <a href="{{ route('panel.price_changes.index') }}" class="btn-link !px-0">← {{ __('price_changes.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('price_changes.choose.title') }}</h1>
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('price_changes.choose.no_goods') }} @allowed('core.inventory.item.create')<a href="{{ route('panel.build_goods.usual') }}" class="btn-link !px-0">{{ __('build_goods.usual.title') }}</a>@endallowed</p>
    @else
        <form method="GET" action="{{ route('panel.price_changes.create') }}" class="card max-w-xl space-y-4">
            <x-form.select name="party" :label="__('price_changes.choose.party')" :options="$suppliers" />
            <div><label for="brand" class="label">{{ __('price_changes.choose.brand') }}</label><input id="brand" name="brand" list="brands" maxlength="60" autocomplete="off" class="input"><datalist id="brands">@foreach ($brands as $brand)<option value="{{ $brand }}"></option>@endforeach</datalist><p class="help">{{ __('price_changes.choose.help') }}</p></div>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('price_changes.choose.next') }}</button>
        </form>
    @endif
</x-layouts.panel>
