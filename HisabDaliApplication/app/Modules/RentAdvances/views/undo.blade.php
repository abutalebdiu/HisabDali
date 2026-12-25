{{-- M55.05 Take back an entry of the advance, with a reason. Needs $voucher, $tenancy. Added by hand (batch 34). --}}
@php use App\Modules\RentTerms\Support\TermWords; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('rent_advances.undo.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_advances.show', $tenancy) }}" class="btn-link !px-0">← {{ __('rent_advances.of', ['name' => $tenancy->party?->name]) }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_advances.undo.title') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.rent_advances.undo.store', $voucher) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <p>{{ __('rent_advances.moves.'.$voucher->voucher_type) }}, {{ Display::date(CarbonImmutable::parse(substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10))) }}, <strong>{{ TermWords::sum((int) $voucher->total_paisa) }}</strong></p><p class="help">{{ __('rent_advances.undo.help') }}</p>
        <x-form.text name="reason" :label="__('rent_advances.fields.reason')" required maxlength="200" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-danger">{{ __('rent_advances.undo.button') }}</button><a href="{{ route('panel.rent_advances.show', $tenancy) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
