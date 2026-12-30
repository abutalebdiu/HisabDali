{{-- M84.03 One part from outside: exchanged, another sum, or taken back. Needs $part, $cost (sees what it cost), $billed. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="$part->name">
    @include('garage_bills::partials.head', ['heading' => $part->name.' × '.$part->qtyText(), 'job' => $part->job])
    <div class="max-w-2xl space-y-4">
        <p class="card">{{ $part->shopName() !== '' ? $part->shopName().' · ' : '' }}{{ Display::date($part->day) }} · {{ __('garage_bills.outside.'.($part->account_id === null ? 'owed' : 'paid')) }}@if ($cost) · {{ __('garage_bills.outside.cost', ['sum' => Money::show($part->cost_paisa)]) }}@endif</p>
        <form method="POST" action="{{ route('panel.garage_outside.update', $part) }}" class="card" novalidate>@csrf @method('PUT')<h2 class="font-semibold">{{ __('garage_bills.outside.change') }}</h2>
            <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="qty" :label="__('garage_bills.fields.qty')" :decimals="3" :value="(float) $part->qty" /><x-form.number name="cost" :label="__('garage_bills.fields.cost')" :value="$cost ? Money::toTaka($part->cost_paisa) : null" /></div>
            <div class="mt-3"><x-form.text name="reason" id="change_reason" :label="__('garage_bills.fields.reason')" maxlength="200" /></div><button type="submit" class="btn-primary mt-3">{{ __('garage_bills.outside.change_save') }}</button></form>
        <form method="POST" action="{{ route('panel.garage_outside.undo', $part) }}" class="card" novalidate>@csrf<h2 class="font-semibold">{{ __('garage_bills.outside.undo') }}</h2><p class="mt-1 text-sm text-gray-600">{{ __('garage_bills.outside.undo_help') }}</p>
            <div class="mt-2"><x-form.text name="reason" id="undo_reason" :label="__('garage_bills.fields.reason')" maxlength="200" /></div>
            @if (! $billed)<label class="mt-2 flex items-center gap-2 py-1"><input type="checkbox" name="drop" value="1" class="size-5" checked> {{ __('garage_bills.outside.drop') }}</label>@endif
            <button type="submit" class="btn-secondary mt-3">{{ __('garage_bills.outside.undo_save') }}</button></form>
        <p class="help">{{ __('garage_bills.outside.unused') }}</p>
    </div>
</x-layouts.panel>
