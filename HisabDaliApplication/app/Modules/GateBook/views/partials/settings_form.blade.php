{{-- M50.06 Days a line is kept and whom to ask. Needs $business, $button. Added by hand (batch 51). --}}
@php use App\Modules\Flats\Support\FlatSettings; use App\Modules\GateBook\Support\GateBook; use App\Support\Display; @endphp
<form method="POST" action="{{ route('panel.gate_book.settings.save') }}" class="space-y-4" novalidate>@csrf
    <x-form.number name="days" :label="__('gate_book.fields.days')" :value="GateBook::days($business)" :decimals="0" maxlength="3" required :help="__('gate_book.settings.days_help', ['min' => Display::number(GateBook::get('days_min')), 'max' => Display::number(GateBook::get('days_max'))])" />
    <x-form.text name="ask" :label="__('gate_book.fields.ask')" :value="FlatSettings::of($business)['gate_ask']" :placeholder="__('gate_book.office')" maxlength="100" :help="__('gate_book.settings.ask_help')" />
    <button type="submit" class="btn-primary">{{ $button }}</button>
</form>
