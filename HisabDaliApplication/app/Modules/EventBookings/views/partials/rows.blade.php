{{-- M68.01 Packages and extras to add. Prices only for who sees sums ($see); another price than that of the list only for who may write it ($own). Needs $packages, $rows, $see, $own. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; $offer = $packages->mapWithKeys(fn ($p) => [(string) $p->id => $p->name.($see ? ' · '.Money::show($p->price_paisa).' '.__('event_bookings.units.'.$p->price_by) : '')])->all(); @endphp
<input type="hidden" name="rows" value="{{ is_scalar(old('rows')) ? (int) old('rows') : 0 }}">
<h3 class="font-medium">{{ __('event_bookings.form.packages') }}</h3>
@error('packages')<p class="error">{{ $message }}</p>@enderror
@if ($packages->isEmpty())<p class="text-sm text-gray-600">{{ __('event_bookings.form.packages_none') }}</p>
@else
    @for ($i = 0; $i < $rows; $i++)
        <div @class(['mt-2 grid gap-2', 'sm:grid-cols-[2fr_1fr]' => $see && $own])><x-form.select :name="'packages['.$i.'][package_id]'" :label="$i === 0 ? __('event_bookings.fields.package_id') : null" :options="$offer" aria-label="{{ __('event_bookings.fields.package_id') }}" />
            @if ($see && $own)<x-form.number :name="'packages['.$i.'][rate]'" :label="$i === 0 ? __('event_bookings.fields.rate') : null" placeholder="{{ __('event_bookings.fields.rate') }}" aria-label="{{ __('event_bookings.fields.rate') }}" />@else @error('packages.'.$i.'.rate')<p class="error">{{ $message }}</p>@enderror @endif</div>
    @endfor
    <p class="help">{{ __($see ? ($own ? 'event_bookings.form.rate_help' : 'event_bookings.form.rate_no') : 'event_bookings.form.no_prices') }}</p>
@endif
<h3 class="mt-4 font-medium">{{ __('event_bookings.form.extras') }}</h3>
@error('extras')<p class="error">{{ $message }}</p>@enderror
@for ($i = 0; $i < $rows; $i++)
    <div @class(['mt-2 grid grid-cols-2 gap-2 border-b border-gray-100 pb-2', 'sm:grid-cols-[2fr_1fr_1fr_1fr]' => $see, 'sm:grid-cols-[2fr_1fr_1fr]' => ! $see])>
        <div class="col-span-2 sm:col-span-1"><x-form.text :name="'extras['.$i.'][name]'" maxlength="120" placeholder="{{ __('event_bookings.form.extra_hint') }}" aria-label="{{ __('event_bookings.fields.extra') }}" /></div>
        <x-form.select :name="'extras['.$i.'][unit]'" :options="__('event_bookings.units')" value="fixed" aria-label="{{ __('event_bookings.fields.unit') }}" />
        <x-form.number :name="'extras['.$i.'][qty]'" :decimals="0" placeholder="{{ __('event_bookings.fields.qty') }}" aria-label="{{ __('event_bookings.fields.qty') }}" />
        @if ($see)<x-form.number :name="'extras['.$i.'][rate]'" placeholder="{{ __('event_bookings.fields.rate') }}" aria-label="{{ __('event_bookings.fields.rate') }}" />@endif
    </div>
@endfor
<button type="submit" name="more" value="1" class="btn-link mt-2 !px-0" formnovalidate>{{ __('event_bookings.form.more') }}</button>
