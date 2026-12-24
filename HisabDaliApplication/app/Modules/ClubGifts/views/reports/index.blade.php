{{-- M51.02 What was given, by month, kind, project or account. Needs what ClubGiftReportController::index() gives. Added by hand (batch 31). --}}
@php use App\Modules\ClubGifts\Support\GiftReport; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('club_gifts::partials.nav', ['at' => 'reports'])
    @php ob_start(); @endphp
        <div><label for="f_by" class="label">{{ __('club_gifts.report.by') }}</label><select id="f_by" name="by" class="input">@foreach (GiftReport::BY as $one)<option value="{{ $one }}" @selected($by === $one)>{{ __('club_gifts.report.bys.'.$one) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3">{{ __('club_gifts.report.note') }}</p>
</x-layouts.panel>
