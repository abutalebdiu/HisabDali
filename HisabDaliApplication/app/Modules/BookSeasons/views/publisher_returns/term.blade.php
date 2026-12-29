{{-- M66.04 Terms of return of one publisher. Needs $party, $term (or null). Written by hand (batch 40). --}}
@php use App\Modules\Stock\Support\Num; $pct = $term?->most_percent_bp === null ? null : rtrim(rtrim(Num::format($term->most_percent_bp, 2), '0'), '.'); @endphp
<x-layouts.panel :title="__('publisher_returns.nav.terms')">
    <h1 class="mb-1 text-xl font-semibold">{{ $party->name }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('publisher_returns.terms.help') }}</p>
    <form method="POST" action="{{ route('panel.publisher_returns.terms.save', $party->id) }}" class="card max-w-2xl" novalidate>@csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="return_days" :label="__('publisher_returns.fields.return_days')" :value="$term?->return_days" :decimals="0" />
            <x-form.number name="most_percent" :label="__('publisher_returns.fields.most_percent')" :value="$pct" />
            <div class="sm:col-span-2"><x-form.text name="words" :label="__('publisher_returns.fields.words')" :value="$term?->words" maxlength="300" /></div>
        </div>
        <div class="mt-6 flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.publisher_returns.terms') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
