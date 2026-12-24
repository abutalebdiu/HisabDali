{{-- M48.02 What was given, by month, kind, fund or account. Needs what DonationReportController::index() gives. Added by hand (batch 30). --}}
@php use App\Modules\MosqueDonations\Support\DonationReport; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('mosque_donations::partials.nav', ['at' => 'reports'])
    @php ob_start(); @endphp
        <div><label for="f_by" class="label">{{ __('mosque_donations.report.by') }}</label><select id="f_by" name="by" class="input">@foreach (DonationReport::BY as $one)<option value="{{ $one }}" @selected($by === $one)>{{ __('mosque_donations.report.bys.'.$one) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3">{{ __('mosque_donations.report.note') }}</p>
</x-layouts.panel>
