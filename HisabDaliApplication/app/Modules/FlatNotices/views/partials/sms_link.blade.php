{{-- M50.05 On the page of dues (FlatCharges): the way to a kind word by SMS. Added by hand (batch 31). --}}
@if (\App\Support\Access\Access::allows('community.building.notice.send'))<a href="{{ route('panel.flat_notices.dues') }}" class="btn-secondary">{{ __('flat_notices.nav.dues') }}</a>@endif
