{{-- M80.07 What the server found in an ad, in plain words. Needs $flags. Added by hand (batch 20). --}}
@php use App\Modules\AdReview\Support\AdFlags; @endphp
<ul class="space-y-1 text-sm text-amber-900">
    @foreach ($flags as $flag)
        <li>{{ AdFlags::words($flag) }} @if (! empty($flag['number']))<a href="{{ route('admin.ads.index', ['q' => $flag['number'], 'status' => 'all']) }}" class="text-indigo-700 hover:underline">{{ __('ad_review.admin.other_ad') }}</a>@endif</li>
    @endforeach
</ul>
