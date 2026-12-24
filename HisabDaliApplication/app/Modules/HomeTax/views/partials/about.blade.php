{{-- M52.06 What these lists are and are not; stands on every page of them. $open = opened from the start. Added by hand (batch 32). --}}
@php use App\Modules\HomeTax\Support\TaxPaper; @endphp
<p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ TaxPaper::notes()[0] }}</p>
<details class="mb-4 text-sm text-gray-700" @if ($open ?? false) open @endif>
    <summary class="cursor-pointer font-medium">{{ __('home_tax.about') }}</summary>
    <p class="mt-1">{{ TaxPaper::notes()[1] }}</p>
    <p class="mt-1">{{ TaxPaper::notes()[2] }}</p>
</details>
