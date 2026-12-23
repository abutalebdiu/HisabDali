{{-- M33.05 On the page of an asset or a vehicle: what it is worth in the books, or how it gets there. Needs $asset. Added by hand (batch 25). --}}
@allowed('core.asset.depreciation.view')
@php
    $depBook = \App\Modules\Depreciation\Models\AssetBook::query()->where('asset_id', $asset->getKey())->where('state', '!=', \App\Modules\Depreciation\Models\AssetBook::CANCELLED)->with(['terms', 'asset'])->first();
    $depAnimal = in_array($asset->asset_type, (array) \App\Modules\Depreciation\Support\DepreciationSettings::get('not_types'), true);
@endphp
@if ($depBook)
    @php $depThere = \App\Modules\Depreciation\Support\Books::ledger($depBook); @endphp
    <section class="card text-sm">
        <div class="flex items-center justify-between gap-2"><h2 class="font-semibold">{{ __('depreciation.asset.title') }}</h2><a href="{{ route('panel.depreciation.books.show', $depBook) }}" class="btn-link text-sm">{{ __('depreciation.asset.open') }}</a></div>
        @if ($depBook->isActive())
            <dl class="mt-2 grid grid-cols-3 gap-2">
                @foreach (['cost' => $depThere['cost'], 'lost' => $depThere['lost'], 'value' => $depThere['cost'] - $depThere['lost']] as $key => $paisa)<div><dt class="text-xs text-gray-500">{{ __('depreciation.register.columns.'.$key) }}</dt><dd class="font-medium">{{ \App\Modules\Ledger\Support\Money::signed($paisa) }}</dd></div>@endforeach
            </dl>
            <p class="mt-1 text-xs text-gray-600">{{ \App\Modules\Depreciation\Support\Books::rule($depBook->term()) }}</p>
        @else
            <p class="mt-1 text-gray-600">{{ __('depreciation.asset.gone') }}</p>
        @endif
    </section>
@elseif (! $depAnimal && $asset->isOwn() && $asset->isActive() && \App\Support\Access\Access::allows('core.asset.depreciation.manage'))
    <p class="text-sm"><a href="{{ route('panel.depreciation.books.create', $asset) }}" class="btn-link !px-0">{{ __('depreciation.asset.add') }}</a></p>
@endif
@endallowed
