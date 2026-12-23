{{-- The two ways that are always there: read the checked entries, ask an expert. Needs $crop (or null); optional $lookId. Added by hand (batch 25). --}}
<div class="flex flex-wrap gap-2">
    @allowed('agri.advice.case.create')
        <a href="{{ route('panel.farm_cases.create', isset($lookId) ? ['photo' => $lookId] : array_filter(['crop' => $crop?->key])) }}" class="btn-primary">{{ __('crop_photos.ask_expert') }}</a>
    @endallowed
    @allowed('agri.advice.knowledge.view')
        <a href="{{ route('panel.farm_knowledge.index', array_filter(['crop' => $crop?->key])) }}" class="btn-secondary">{{ __('crop_photos.read_list') }}</a>
    @endallowed
</div>
