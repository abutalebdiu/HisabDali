{{-- M55.02 The next term. Needs $agreement, $tenancy, $form, $was, $rises, $key. Added by hand (batch 34). --}}
@php use App\Modules\RentTerms\Support\TermWords; $title = __('rent_agreements.form.renew', ['name' => $tenancy->party?->name]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_agreements.show', $agreement) }}" class="btn-link !px-0">← {{ __('rent_agreements.singular') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $tenancy->unit->fullLabel() }}. {{ __('rent_agreements.form.renew_help', ['term' => TermWords::term($agreement), 'sum' => TermWords::sum($was)]) }}@if ($rises) {{ __('rent_agreements.form.renew_rise', ['rise' => TermWords::rise($agreement)]) }}@endif</p>
    @foreach (['form', 'form_key'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <form method="POST" action="{{ route('panel.rent_agreements.renew.store', $agreement) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
        @include('rent_terms::rent_agreements._form')
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('rent_agreements.form.renew_button') }}</button><a href="{{ route('panel.rent_agreements.show', $agreement) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
