{{-- M78.03 The sale of vaccines that were given to the animals of one owner. Needs $row, $rows, $today, $accounts, $cash. Added by hand (batch 45). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\VetVaccines\Support\Sells; use App\Support\Display;
    $was = session()->hasOldInput('day');
@endphp
<x-layouts.panel :title="__('vet_vaccines.sell.title')">
    <a href="{{ route('panel.vet_vaccines.show', $row) }}" class="btn-link !px-0">← {{ $row->name }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vet_vaccines.sell.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $row->animal->party->name }}. {{ __('vet_vaccines.sell.help') }}</p>
    <form method="POST" action="{{ route('panel.vet_vaccines.sell.store', $row) }}" class="max-w-2xl space-y-4" novalidate>@csrf
        @error('rows')<p class="error">{{ $message }}</p>@enderror
        @foreach ($rows as $v)
            @php $at = 'rows.'.$v->id; $price = Sells::price($v); @endphp
            <fieldset class="card space-y-3"><legend class="float-left w-full"><label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="rows[{{ $v->id }}][on]" value="1" class="h-5 w-5 accent-emerald-600" @checked($was ? is_array(old($at)) : true)> <span><span class="block font-medium">{{ $v->name }}</span><span class="block text-sm text-gray-600">{{ $v->animal->label() }}@if ($v->lotLabel() !== '') · {{ __('vet_vaccines.lot', ['no' => $v->lotLabel()]) }}@endif</span></span></label></legend>
                <div class="clear-both grid grid-cols-2 gap-3 pt-2"><x-form.number :name="'rows['.$v->id.'][qty]'" :label="__('vet_vaccines.sell.qty').' ('.$v->item->unitSymbol().')'" :value="1" :decimals="3" /><x-form.number :name="'rows['.$v->id.'][rate]'" :label="__('vet_vaccines.sell.rate')" :value="$price === null ? null : Money::toTaka($price)" :decimals="2" /></div></fieldset>
        @endforeach
        <section class="card space-y-4">
            <x-form.date name="day" :label="__('vet_vaccines.sell.day')" :value="$today" :max="$today" required />
            @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('vet_vaccines.sell.pay'), 'options' => (array) __('vet_vaccines.sell.pays'), 'value' => 'now', 'required' => true])
            <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="amount" :label="__('vet_vaccines.sell.amount')" :decimals="2" :help="__('vet_vaccines.sell.amount_help')" />
                @if (count($accounts) > 1)<x-form.select name="account_id" :label="__('vet_vaccines.sell.account')" :options="$accounts" :value="$cash" />@endif</div>
            @error('override_reason')<x-form.text name="override_reason" :label="__('vet_visits.fields.override_reason')" maxlength="200" />@enderror
        </section>
        <button type="submit" class="btn-primary">{{ __('vet_vaccines.sell.save') }}</button>
    </form>
</x-layouts.panel>
