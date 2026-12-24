{{-- M50.02 Bills of a month to print. Needs $months, $month, $per, $flats. Added by hand (batch 31). --}}
<x-layouts.panel :title="__('flat_charges.bills.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('flat_charges.bills.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('flat_charges.bills.help') }}</p>
    @include('flat_charges::partials.nav')
    @if ($flats === [])<p class="card max-w-3xl text-gray-600">{{ __('flat_charges.none_yet') }}</p>@else
        <form method="GET" action="{{ route('panel.flat_charges.bills.print') }}" class="card max-w-2xl space-y-4">
            <div class="grid gap-4 sm:grid-cols-2"><div><label class="label" for="b_month">{{ __('flat_charges.fields.bill_month') }}</label><select id="b_month" name="month" class="input">@foreach ($months as $k => $name)<option value="{{ $k }}" @selected($k === $month)>{{ $name }}</option>@endforeach</select></div>
                <div><label class="label" for="b_flat">{{ __('flat_charges.fields.rows') }}</label><select id="b_flat" name="flat" class="input"><option value="">{{ __('flat_charges.all_flats') }}</option>@foreach ($flats as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div></div>
            <fieldset><legend class="label">{{ __('flat_charges.fields.per') }}</legend><div class="flex flex-wrap gap-4">@foreach ($per as $n)<label class="flex items-center gap-2 text-sm"><input type="radio" name="per" value="{{ $n }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($loop->first)> {{ __('flat_charges.bills.per.'.$n) }}</label>@endforeach</div></fieldset>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="owing" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" checked> {{ __('flat_charges.bills.only_owing') }}</label>
            <button type="submit" class="btn-primary">{{ __('flat_charges.buttons.bills') }}</button>
        </form>
    @endif
</x-layouts.panel>
