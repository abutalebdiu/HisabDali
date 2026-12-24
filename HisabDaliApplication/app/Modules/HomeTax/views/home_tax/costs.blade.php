{{-- M52.06 Costs of living by the lines of IT-10BB (2023). Needs $year, $part, $content, $f. Written by hand (batch 32). --}}
@php use App\Modules\HomeTax\Support\TaxForm; @endphp
<x-layouts.panel :title="__('home_tax.parts.costs')">
    @include('home_tax::partials.steps')
    @include('home_tax::partials.lines_form', ['lines' => [...TaxForm::COSTS, TaxForm::OUT]])
</x-layouts.panel>
