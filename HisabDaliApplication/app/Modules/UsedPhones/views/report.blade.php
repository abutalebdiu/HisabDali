{{-- M63.04 Used phones sold and earned (/panel/used_phones/report?by=month|phone). Needs what UsedPhoneController::report gives. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\UsedPhones\Support\UsedFigures; use App\Support\Display; @endphp
<x-layouts.panel :title="__('used_phones.report.title')">
    @include('used_phones::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('used_phones.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (UsedFigures::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('used_phones.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('used_phones.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
    <p class="card mt-6 max-w-3xl">{{ __('used_phones.list.stock', ['n' => Display::number($stock['n'])]) }} · {{ __('used_phones.list.stock_cost', ['sum' => Money::show($stock['paisa'])]) }}</p>
</x-layouts.panel>
