{{-- M62.05 A discount of a season: for what, how much, which days (/panel/eid_seasons/{season}/discounts/create). Needs what EidDiscountController::create gives. Added by hand (batch 38). --}}
@php use App\Modules\EidSeasons\Models\EidDiscount; use App\Modules\Ledger\Support\Money; use App\Support\Display; $scope = is_string(old('scope')) ? old('scope') : 'shop'; $kind = is_string(old('kind')) ? old('kind') : 'percent'; @endphp
<x-layouts.panel :title="__('eid_seasons.buttons.add')">
    <a href="{{ route('panel.eid_seasons.show', $eidSeason) }}" class="btn-link !px-0">← {{ $eidSeason->label() }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('eid_seasons.buttons.add') }}</h1>
    <form method="POST" action="{{ route('panel.eid_seasons.discounts.store', $eidSeason) }}" class="max-w-2xl space-y-4" novalidate>@csrf
        @error('form')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
        @if (session('eid_below'))
            <div class="card border-amber-300 bg-amber-50 text-sm" role="alert"><p class="font-medium">{{ __('eid_seasons.below.title', ['n' => Display::number((int) session('eid_below_count'))]) }}</p>
                <ul class="mt-1">@foreach ((array) session('eid_below') as $b)<li>{{ __('eid_seasons.below.line', ['name' => $b['name'], 'price' => Money::show($b['price']), 'cost' => Money::show($b['cost'])]) }}</li>@endforeach</ul>
                <label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="confirm_below" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('eid_seasons.below.yes') }}</label></div>
        @endif
        <fieldset class="card space-y-2"><legend class="font-semibold">{{ __('eid_seasons.fields.scope') }}</legend>@error('scope')<p class="error">{{ $message }}</p>@enderror
            @foreach (['shop' => null, 'category' => ['category_id', $categories], 'good' => ['cloth_good_id', $goods], 'item' => ['item_id', $items]] as $key => $of)
                @continue($of !== null && $of[1] === [])
                <label class="flex items-center gap-2 pt-1"><input type="radio" name="scope" value="{{ $key }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($scope === $key)>{{ __('eid_seasons.scopes.'.$key) }}</label>
                @if ($of)<div class="pl-7"><x-form.select :name="$of[0]" :options="$of[1]" :aria-label="__('eid_seasons.fields.'.$of[0])" /></div>@endif
            @endforeach
            <p class="help">{{ __('eid_seasons.scopes_help') }}</p></fieldset>
        <fieldset class="card space-y-2"><legend class="font-semibold">{{ __('eid_seasons.fields.kind') }}</legend>
            <div class="flex items-end gap-3"><label class="flex items-center gap-2 pb-2"><input type="radio" name="kind" value="percent" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($kind === 'percent')>{{ __('eid_seasons.kinds.percent') }}</label><div class="w-32"><x-form.number name="percent" :aria-label="__('eid_seasons.fields.percent')" /></div></div>
            <div class="flex items-end gap-3"><label class="flex items-center gap-2 pb-2"><input type="radio" name="kind" value="taka" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($kind === 'taka')>{{ __('eid_seasons.kinds.taka') }}</label><div class="w-32"><x-form.number name="off" :aria-label="__('eid_seasons.fields.off')" /></div></div>
            <p class="help">{{ __('eid_seasons.most', ['n' => Display::number($limit === null ? $most : min($most, $limit))]) }}</p></fieldset>
        <section class="card grid gap-3 sm:grid-cols-2"><x-form.date name="from_on" :label="__('eid_seasons.fields.from_on')" /><x-form.date name="to_on" :label="__('eid_seasons.fields.to_on')" /><p class="help sm:col-span-2">{{ __('eid_seasons.days_help', ['days' => $eidSeason->days()]) }}</p></section>
        <button type="submit" class="btn-primary">{{ __('eid_seasons.buttons.start') }}</button>
    </form>
</x-layouts.panel>
