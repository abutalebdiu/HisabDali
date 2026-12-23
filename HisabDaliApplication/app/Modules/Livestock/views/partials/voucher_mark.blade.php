{{-- M30.02 On the page of a voucher or an expense: the record of an animal it belongs to. Needs $voucher. Added by hand (batch 25). --}}
@php $animalRecord = \App\Modules\Livestock\Support\RecordKeeper::recordOf($voucher); @endphp
@if ($animalRecord)
    @php $animalWords = __('livestock.voucher_of', ['who' => $animalRecord->batch ? $animalRecord->unitRow->asset->name.': '.$animalRecord->batch->operation->title : $animalRecord->unitRow->label(), 'kind' => __('livestock.records.'.$animalRecord->kind)]); @endphp
    <p class="mb-4 text-sm text-gray-700">@allowed('agri.livestock.unit.view')<a href="{{ route('panel.livestock.records.show', $animalRecord) }}" class="btn-link !px-0">{{ $animalWords }}</a>@else{{ $animalWords }}@endallowed</p>
@endif
