{{-- M48.07 Adding or changing an asset (/panel/mosque_assets/create?type=land, /panel/mosque_assets/{asset}/edit). Needs what AssetsController::formData gives, $formKey (null when changing). Added by hand (batch 30). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $new = $formKey !== null; $f = fn (string $key) => __('mosque_assets.fields.'.$key); $title = $new ? __('mosque_assets.new.'.$asset->asset_type) : __('mosque_assets.change', ['name' => $asset->name]);
    $land = filled($row->mouza) || filled($row->deed_no) || filled($row->dag);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.mosque_assets.create') : route('panel.mosque_assets.show', $asset) }}" class="btn-link !px-0">← {{ $new ? __('mosque_assets.pick') : $asset->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($errors->any())<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $errors->first('form') ?: __('mosque_assets.look_again') }}</p>@endif
    <form method="POST" action="{{ $new ? route('panel.mosque_assets.store') : route('panel.mosque_assets.update', $asset) }}" class="max-w-3xl space-y-4" novalidate>@csrf
        @if ($new)<input type="hidden" name="type" value="{{ $asset->asset_type }}"><input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">@else @method('PUT')@endif
        <section class="card grid gap-3 sm:grid-cols-2">
            <x-form.text name="name" :label="$f('name')" :value="$asset->name" maxlength="100" :placeholder="$new ? __('mosque_assets.examples.'.$asset->asset_type) : null" required />
            @if ($place)
                <x-form.select name="used_for" :label="$f('used_for')" :options="__('mosque_assets.uses')" :value="$row->used_for" />
                <x-form.text name="address" :label="$f('address')" :value="$asset->address" maxlength="250" :help="__('mosque_assets.help.address')" />
                <div class="grid grid-cols-2 gap-2"><x-form.number name="area_value" :decimals="4" :label="$f('area_value')" :value="$asset->area_value !== null ? rtrim(rtrim((string) $asset->area_value, '0'), '.') : null" /><x-form.select name="area_unit" :label="$f('area_unit')" :options="$units" :value="$unit" /></div>
            @else
                <x-form.number name="pieces" :decimals="0" :label="$f('pieces')" :value="$row->pieces" />
                <x-form.text name="kept_at" :label="$f('kept_at')" :value="$row->kept_at" maxlength="120" :placeholder="__('mosque_assets.examples.kept_at')" />
                <x-form.select name="condition" :label="$f('condition')" :options="__('mosque_assets.conditions')" :value="$row->condition" />
                <x-form.date name="looked_on" :label="$f('looked_on')" :value="$row->looked_on?->toDateString()" />
            @endif
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('mosque_assets.sections.came') }}</h2><div class="mt-3 grid gap-3 sm:grid-cols-2">
            <x-form.select name="came" :label="$f('came')" :options="__('mosque_assets.came')" :value="$row->came" />
            <x-form.text name="came_by" :label="$f('came_by')" :value="$row->came_by" maxlength="120" :help="__('mosque_assets.help.came_by')" />
            <x-form.date name="came_on" :label="$f('came_on')" :value="$row->came_on?->toDateString()" />
            <x-form.number name="cost" :label="$f('cost')" :value="$asset->purchase_cost_paisa ? Money::toTaka($asset->purchase_cost_paisa) : null" :help="__('mosque_assets.help.cost')" />
        </div></section>
        @if ($place)
            <details class="card" @if ($land || $asset->asset_type === 'land' || $errors->hasAny(['mouza', 'dag', 'khatian', 'deed_no', 'deed_on', 'waqf_no', 'mutawalli'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('mosque_assets.sections.papers') }}</summary><p class="mt-1 text-sm text-gray-600">{{ __('mosque_assets.help.papers') }}</p><div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach (['mouza' => 80, 'dag' => 120, 'khatian' => 120, 'deed_no' => 60] as $key => $max)<x-form.text :name="$key" :label="$f($key)" :value="$key === 'mouza' ? $row->mouza : Display::digits((string) $row->{$key})" :maxlength="$max" />@endforeach
                <x-form.date name="deed_on" :label="$f('deed_on')" :value="$row->deed_on?->toDateString()" />
                <x-form.text name="waqf_no" :label="$f('waqf_no')" :value="Display::digits((string) $row->waqf_no)" maxlength="60" />
                <x-form.text name="mutawalli" :label="$f('mutawalli')" :value="$row->mutawalli" maxlength="120" />
            </div></details>
            <details class="card" @if ($row->rent_paisa || $row->used_by || $errors->hasAny(['used_by', 'rent', 'rent_per', 'rent_from', 'rent_words'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('mosque_assets.sections.rent') }}</summary><div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-form.text name="used_by" :label="$f('used_by')" :value="$row->used_by" maxlength="120" />
                <div class="grid grid-cols-2 gap-2"><x-form.number name="rent" :label="$f('rent')" :value="$row->rent_paisa ? Money::toTaka($row->rent_paisa) : null" /><x-form.select name="rent_per" :label="$f('rent_per')" :options="__('mosque_assets.per')" :value="$row->rent_per ?? 'month'" /></div>
                <x-form.date name="rent_from" :label="$f('rent_from')" :value="$row->rent_from?->toDateString()" />
                <x-form.text name="rent_words" :label="$f('rent_words')" :value="$row->rent_words" maxlength="200" />
            </div></details>
            <details class="card" @if ($row->dispute || $errors->has('dispute')) open @endif><summary class="cursor-pointer font-semibold">{{ __('mosque_assets.sections.dispute') }}</summary><div class="mt-3"><x-form.textarea name="dispute" :label="$f('dispute')" :value="$row->dispute" maxlength="500" /></div></details>
        @endif
        <section class="card"><x-form.textarea name="notes" :label="$f('notes')" :value="$asset->notes" maxlength="500" /></section>
        <button type="submit" class="btn-primary w-full justify-center py-3 sm:w-auto">{{ __('mosque_assets.buttons.keep') }}</button>
    </form>
</x-layouts.panel>
