{{--
    M15.14 The fields of a vehicle or big machine. Needs $listing, $big, $kinds, $noPapers (kinds without vehicle papers),
    $brands, $categories, $items. A registration number that is kept is never sent back to the page. Added by hand (batch 17).
--}}
@php
    use App\Modules\BigListings\Models\BigListing;
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Sellers\Models\SellerStore;

    $f = fn (string $name) => __('big_listings.fields.'.$name);
    $h = fn (string $name) => __('big_listings.help.'.$name);
    $days = collect(SellerStore::DAYS)->mapWithKeys(fn ($d) => [$d => __('seller_store.days.'.$d)])->all();
    $mobile = $big->call_mobile === null ? null : preg_replace('/^\+88/', '', $big->call_mobile);
@endphp
<div class="space-y-4" id="big_form" data-no-papers="{{ implode(' ', $noPapers) }}">
    <section class="card">
        <h2 class="mb-3 font-semibold">{{ __('big_listings.sections.what') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="big_kind_id" :label="$f('big_kind_id')" :value="$big->big_kind_id" :options="$kinds" required />
            <x-form.select name="category_id" :label="$f('category_id')" :value="$listing->category_id ?? array_key_first($categories)" :options="$categories" required />
            <x-form.text name="name" :label="$f('name')" :value="$listing->name" :help="$h('name')" maxlength="140" required />
            <x-form.text name="name_en" :label="$f('name_en')" :value="$listing->name_en" maxlength="140" />
            <x-form.select name="big_brand_id" :label="$f('big_brand_id')" :value="$big->big_brand_id" :options="$brands" />
            <x-form.text name="brand_text" :label="$f('brand_text')" :value="$big->brand_text" :help="$h('brand_text')" maxlength="60" />
            <x-form.text name="model" :label="$f('model')" :value="$big->model" maxlength="80" />
            <x-form.number name="made_year" :label="$f('made_year')" :value="$big->made_year" :decimals="0" />
            <x-form.select name="condition" :label="$f('condition')" :value="$big->condition" :options="__('big_listings.options.condition')" required />
            <x-form.number name="km" :label="$f('km')" :value="$big->km" :decimals="0" />
            <x-form.select name="fuel" :label="$f('fuel')" :value="$big->fuel" :options="__('big_listings.options.fuel')" />
            <x-form.select name="gear" :label="$f('gear')" :value="$big->gear" :options="__('big_listings.options.gear')" />
            <x-form.number name="cc" :label="$f('cc')" :value="$big->cc" :decimals="0" />
            <x-form.select name="past" :label="$f('past')" :value="$big->past" :options="__('big_listings.options.past')" />
            <x-form.select name="item_id" :label="$f('item_id')" :value="$big->item_id" :options="$items" :help="$h('item_id')" />
            <div class="sm:col-span-2"><x-form.textarea name="description" :label="$f('description')" :value="$listing->description" :help="$h('description')" maxlength="5000" rows="5" /></div>
        </div>
    </section>

    <section class="card">
        <h2 class="mb-3 font-semibold">{{ __('big_listings.sections.papers') }}</h2>
        <p class="help" data-papers-off hidden>{{ $h('no_papers') }}</p>
        <div class="grid gap-4 sm:grid-cols-2" data-papers>
            <x-form.select name="registration" :label="$f('registration')" :value="$big->registration" :options="__('big_listings.options.paper')" required />
            <div>
                <label for="registration_no" class="label">{{ $f('registration_no') }}</label>
                {{-- Never with a value, also not what was typed before a refusal. --}}
                <input type="text" id="registration_no" name="registration_no" maxlength="40" autocomplete="off" @class(['input', 'input-error' => $errors->has('registration_no')])>
                <p class="help">{{ $big->registration_shown ? __('big_listings.help.registration_kept', ['number' => $big->registration_shown]) : $h('registration_no') }}</p>
                @error('registration_no')<p class="error">{{ $message }}</p>@else @if (filled(old('registration_no')))<p class="error">{{ $h('registration_again') }}</p>@endif @enderror
            </div>
            <x-form.select name="fitness" :label="$f('fitness')" :value="$big->fitness" :options="__('big_listings.options.paper')" required />
            <x-form.date name="fitness_until" :label="$f('fitness_until')" :value="$big->fitness_until?->toDateString()" />
            <x-form.select name="tax_token" :label="$f('tax_token')" :value="$big->tax_token" :options="__('big_listings.options.paper')" required />
            <x-form.date name="tax_until" :label="$f('tax_until')" :value="$big->tax_until?->toDateString()" />
        </div>
    </section>

    <section class="card">
        <h2 class="mb-3 font-semibold">{{ __('big_listings.sections.price') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="price_kind" :label="$f('price_kind')" :value="$big->price_kind" :options="__('big_listings.options.price_kind')" :help="$h('price_kind')" required />
            <x-form.number name="price" :label="$f('price')" :value="$big->price_paisa === null ? null : Money::toTaka($big->price_paisa)" />
        </div>
    </section>

    <section class="card">
        <h2 class="mb-3 font-semibold">{{ __('big_listings.sections.visit') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.mobile name="call_mobile" :label="$f('call_mobile')" :value="$mobile" :help="$h('call_mobile')" required />
            <x-form.text name="view_place" :label="$f('view_place')" :value="$big->view_place" :help="$h('view_place')" maxlength="200" />
            <x-form.text name="view_from" type="time" :label="$f('view_from')" :value="$big->view_from" required />
            <x-form.text name="view_to" type="time" :label="$f('view_to')" :value="$big->view_to" required />
            <x-form.checkboxes name="view_days" :label="$f('view_days')" :value="$big->view_days ?? []" :options="$days" :help="$h('view_days')" />
        </div>
    </section>
</div>
{{-- Without this script every field is there; BigListings drops what the kind does not have. --}}
<script>
    (() => {
        const form = document.getElementById('big_form'), kind = document.getElementById('big_kind_id'), none = form.dataset.noPapers.split(' ');
        const look = () => {
            const off = kind.value !== '' && none.includes(kind.value);
            form.querySelector('[data-papers]').hidden = off;
            form.querySelector('[data-papers]').classList.toggle('hidden', off);
            form.querySelector('[data-papers-off]').hidden = ! off;
        };
        kind.addEventListener('change', look);
        look();
    })();
</script>
