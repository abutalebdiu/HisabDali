{{--
    M13.18 VAT rate of each item: one picker per item; empty means the
    business's default rate. Written by hand.
--}}
<x-layouts.panel :title="__('vat.items.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-3">{{ __('vat.items.title') }}</h1>

    @include('vat::partials.nav')

    @unless ($enabled)
        <p class="card text-amber-800 bg-amber-50 mb-3">{{ __('vat.off_notice') }}</p>
    @endunless
    <p class="help mb-3">{{ __('vat.items.help', ['default' => $defaultLabel ?? __('vat.items.no_default')]) }}</p>

    <form method="GET" action="{{ route('panel.vat.items') }}" class="flex flex-wrap gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="type" class="input max-w-[12rem]" aria-label="{{ __('vat.items.type') }}">
            <option value="">{{ __('vat.items.all_types') }}</option>
            @foreach (\App\Modules\Items\Models\Item::TYPES as $t)
                <option value="{{ $t }}" @selected($type === $t)>{{ __('vat.items.types.'.$t) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($items->isEmpty())
        <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
    @else
        <form method="POST" action="{{ route('panel.vat.items_update') }}" novalidate>
            @csrf
            @method('PUT')
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('vat.items.item') }}</th>
                            <th>{{ __('vat.items.type') }}</th>
                            <th>{{ __('vat.items.rate') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            @php $id = (string) $item->getKey(); @endphp
                            <tr>
                                <td><label for="rate_{{ $id }}">{{ $item->name }}</label></td>
                                <td>{{ __('vat.items.types.'.$item->item_type) }}</td>
                                <td>
                                    <select id="rate_{{ $id }}" name="rates[{{ $id }}]" class="input" @unless (\App\Support\Access\Access::allows('core.ledger.vat.update')) disabled @endunless>
                                        <option value="">{{ __('vat.items.use_default') }}</option>
                                        @foreach ($rates as $rateId => $label)
                                            <option value="{{ $rateId }}" @selected(($chosen[$id] ?? '') === $rateId)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @allowed('core.ledger.vat.update')
            <div class="flex gap-2 mt-3">
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            </div>
            @endallowed
        </form>

        <div class="mt-4">{{ $items->links() }}</div>
    @endif
</x-layouts.panel>
