{{-- M33.05 The boxes of a rule: how, how much a year or how many years, what is left at the end. Needs $never (land), $proposal, $term (the rule now, or null). Added by hand (batch 25). --}}
@php
    use App\Modules\Depreciation\Models\DepreciationTerm; use App\Modules\Depreciation\Support\Books; use App\Modules\Depreciation\Support\DepreciationSettings; use App\Modules\Ledger\Support\Money;
    $methodNow = old('method', $term?->method ?? ($never ? DepreciationTerm::NONE : DepreciationTerm::STRAIGHT));
    $rateNow = $term !== null ? ($term->rate_bp === null ? null : $term->rate_bp / 100) : ($never ? null : $proposal['bp'] / 100);
@endphp
@if ($never)
    <input type="hidden" name="method" value="{{ DepreciationTerm::NONE }}"><p class="text-sm text-gray-700">{{ __('depreciation.create.land') }}</p>
@else
    <fieldset><legend class="label">{{ __('depreciation.fields.method') }}</legend>
        <div class="space-y-2 text-sm">
            @foreach (DepreciationTerm::METHODS as $method)<label class="flex items-start gap-2"><input type="radio" name="method" value="{{ $method }}" class="mt-1" @checked($methodNow === $method)><span><span class="font-medium">{{ __('depreciation.methods.'.$method) }}</span><span class="block text-xs text-gray-600">{{ __('depreciation.method_help.'.$method) }}</span></span></label>@endforeach
        </div>
        @error('method')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <div class="grid gap-4 sm:grid-cols-3" data-hide-for="none">
        <x-form.number name="rate" :label="__('depreciation.fields.rate')" :value="$rateNow" :help="__('depreciation.help.rate')" />
        <x-form.number name="years" :label="__('depreciation.fields.years')" :value="$term?->life_months === null ? null : round($term->life_months / 12, 2)" :help="__('depreciation.help.years')" />
        <x-form.number name="residual" :label="__('depreciation.fields.residual')" :value="$term !== null && $term->residual_paisa > 0 ? Money::toTaka($term->residual_paisa) : null" :help="__('depreciation.help.residual')" />
    </div>
    <details class="rounded-lg bg-gray-50 px-3 py-2 text-sm" data-hide-for="none">
        <summary class="cursor-pointer font-medium">{{ __('depreciation.proposal.title', ['kind' => __('depreciation.proposal.kinds.'.$proposal['key']), 'rate' => Books::rate($proposal['bp'])]) }}</summary>
        <p class="mt-1 text-xs text-gray-600">{{ __('depreciation.proposal.note') }}</p>
        <ul class="mt-1 text-xs text-gray-700">@foreach ((array) DepreciationSettings::get('proposals') as $key => $bp)<li>{{ __('depreciation.proposal.kinds.'.$key) }}: {{ Books::rate((int) $bp) }}%</li>@endforeach</ul>
        <p class="mt-1 text-xs text-gray-500">{{ __('depreciation.proposal.source') }}</p>
    </details>
@endif
