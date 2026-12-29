{{-- M73.05 What was given, by month, kind, fund or account. Needs what SchoolGiftReportController::index() gives. Added by hand (batch 43). --}}
@php use App\Modules\SchoolGifts\Support\GiftReport; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('school_gifts::partials.nav', ['at' => 'reports'])
    @php ob_start(); @endphp
        <div><label for="f_by" class="label">{{ __('school_gifts.report.by') }}</label><select id="f_by" name="by" class="input">@foreach (GiftReport::BY as $one)<option value="{{ $one }}" @selected($by === $one)>{{ __('school_gifts.report.columns.'.$one) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3">{{ __('school_gifts.report.note') }}</p>
</x-layouts.panel>
