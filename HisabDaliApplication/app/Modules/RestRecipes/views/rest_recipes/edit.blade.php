{{-- M82.03 Writing the recipe of a dish; a raw material that is missing is added below. Needs $dish, $anchor, $recipe, $materials, $units, $rows, $mayAdd. Added by hand (batch 46). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_recipes.of', ['name' => $dish->title()])">
    <a href="{{ route('panel.rest_recipes.show', $dish) }}" class="btn-link !px-0">← {{ $dish->title() }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold">{{ __('rest_recipes.of', ['name' => $dish->title()]) }}</h1>
    @if ($materials === [])<p class="card mb-4 max-w-3xl text-gray-600">{{ __('rest_recipes.no_materials') }}</p>
    @else
        <form method="POST" action="{{ route('panel.rest_recipes.update', $dish) }}" class="card mb-4 max-w-3xl space-y-4" novalidate>
            @csrf
            @method('PUT')
            <div class="max-w-sm"><x-form.number name="yield_qty" :label="__('rest_recipes.fields.yield_qty')" :decimals="3" :value="$recipe ? Display::quantity($recipe->yield_qty) : null" required :help="$anchor->size === 'full' ? __('rest_recipes.help.yield_qty') : __('rest_recipes.help.yield_first', ['size' => $anchor->sizeWord()])" /></div>
            <fieldset><legend class="font-semibold">{{ __('rest_recipes.things') }}</legend><p class="help mb-3 !mt-1">{{ __('bake_recipes.help.lines') }}</p>
                @error('lines')<p class="error mb-2">{{ $message }}</p>@enderror
                @include('bake_recipes::bake_recipes._lines', ['field' => 'lines', 'have' => $recipe?->lines->map(fn ($l) => ['item_id' => (string) $l->item_id, 'qty' => (string) $l->qty, 'unit_id' => (string) $l->unit_id])->all() ?? []])
                <p class="help">{{ __('bake_recipes.help.more') }} {{ __('rest_recipes.help.made') }}</p></fieldset>
            <x-form.textarea name="method" :label="__('bake_recipes.fields.method')" :value="$recipe?->method" maxlength="2000" rows="4" />
            <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.rest_recipes.show', $dish) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
    @if ($mayAdd)
        <form method="POST" action="{{ route('panel.rest_recipes.material', $dish) }}" class="card max-w-3xl space-y-3" novalidate>
            @csrf
            <h2 class="font-semibold">{{ __('rest_recipes.raw.title') }}</h2>
            @if ($errors->raw->any())<p class="error" role="alert">{{ $errors->raw->first() }}</p>@endif
            <x-form.text name="raw_name" :label="__('rest_recipes.fields.raw_name')" maxlength="100" />
            @include('dairy_cows::partials.radios', ['name' => 'raw_unit', 'label' => __('rest_recipes.fields.raw_unit'), 'options' => (array) __('rest_recipes.raw_units'), 'value' => 'kg'])
            <button type="submit" class="btn-secondary">{{ __('rest_recipes.raw.button') }}</button>
            <p class="help">{{ __('rest_recipes.raw.help') }}</p>
        </form>
    @endif
</x-layouts.panel>
