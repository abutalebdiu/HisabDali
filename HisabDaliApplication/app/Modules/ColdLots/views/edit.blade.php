{{-- M61.02 Words of a lot and its rent; a slip written wrongly is taken back here. Needs $lot, $billed, $usual (rent by the rates, when the lot has none). Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)])">
    <a href="{{ route('panel.cold_lots.show', $lot) }}" class="btn-link !px-0">← {{ __('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)]) }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $lot->party?->name }}</h1>
    <form method="POST" action="{{ route('panel.cold_lots.update', $lot) }}" class="card grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>
        @csrf @method('PUT')
        <x-form.text name="variety" :label="__('cold_lots.fields.variety')" :value="$lot->variety" maxlength="80" />
        <x-form.text name="mark" :label="__('cold_lots.fields.mark')" :value="$lot->mark" maxlength="120" />
        <x-form.number name="rent" :label="__('cold_lots.fields.rent')" :value="$lot->rent_paisa === null ? null : Money::toTaka($lot->rent_paisa)" :help="$billed ? __('cold_lots.help.rent_billed') : ($usual !== null ? __('cold_lots.help.rent_usual', ['n' => Money::show($usual)]) : __('cold_lots.help.rent'))" />
        <x-form.text name="note" :label="__('cold_lots.fields.note')" :value="$lot->note" maxlength="300" />
        <div class="flex gap-2 sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.cold_lots.show', $lot) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    <form method="POST" action="{{ route('panel.cold_lots.destroy', $lot) }}" class="card mt-6 max-w-2xl space-y-3" novalidate>
        @csrf @method('DELETE')
        <h2 class="font-semibold">{{ __('cold_lots.undo') }}</h2>
        <p class="text-sm text-gray-600">{{ __('cold_lots.help.undo') }}</p>
        <x-form.text name="reason" :label="__('cold_lots.fields.reason')" maxlength="200" required />
        <button type="submit" class="btn-danger">{{ __('cold_lots.undo') }}</button>
    </form>
</x-layouts.panel>
