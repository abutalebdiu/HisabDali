{{-- What the question is about: field, age of the crop, place as district and upazila only. Needs $case. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<dl class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
    <div><dt class="inline text-gray-600">{{ __('farm_cases.facts.crop') }}:</dt> <dd class="inline">{{ $case->crop?->label() }}</dd></div>
    @if ($case->plant_part)<div><dt class="inline text-gray-600">{{ __('farm_cases.facts.part') }}:</dt> <dd class="inline">{{ __('crop_photos.parts.'.$case->plant_part) }}</dd></div>@endif
    @if ($case->began_days !== null)<div><dt class="inline text-gray-600">{{ __('farm_cases.facts.began') }}:</dt> <dd class="inline">{{ __('farm_cases.facts.days_ago', ['days' => Display::number($case->began_days)]) }}</dd></div>@endif
    @if ($case->crop_days !== null)<div><dt class="inline text-gray-600">{{ __('farm_cases.facts.crop_days') }}:</dt> <dd class="inline">{{ __('farm_cases.facts.days', ['days' => Display::number($case->crop_days)]) }}</dd></div>@endif
    @if ($case->area_dec !== null)<div><dt class="inline text-gray-600">{{ __('farm_cases.facts.area') }}:</dt> <dd class="inline">{{ __('farm_cases.facts.decimal', ['area' => Display::quantity($case->area_dec)]) }}</dd></div>@endif
    @if ($case->placeLabel() !== '')<div><dt class="inline text-gray-600">{{ __('farm_cases.facts.place') }}:</dt> <dd class="inline">{{ $case->placeLabel() }}</dd></div>@endif
    @if ($case->tried)<div class="sm:col-span-2"><dt class="inline text-gray-600">{{ __('farm_cases.facts.tried') }}:</dt> <dd class="inline break-words">{{ $case->tried }}</dd></div>@endif
</dl>
