{{-- M63.02 Work under warranty in numbers (?by=brand|center|result). Needs $entry, $period, $by, $columns, $rows, $totals. Written by hand (batch 38). --}}
@php use App\Modules\Warranties\Support\ClaimReport; @endphp
<x-layouts.panel :title="__('warranty_claims.report.title')">
    <a href="{{ route('panel.warranty_claims.index') }}" class="btn-link !px-0">← {{ __('warranty_claims.title') }}</a>
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('warranty_claims.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (ClaimReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('warranty_claims.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('warranty_claims.report.help') }}</p>
    @include('reports::partials.table', ['money' => false])
</x-layouts.panel>
