{{-- M81.12 On the page of a service: the stars of all providers for this work; draws nothing while too few gave some. Needs $item. Added by hand (batch 24). --}}
@php $all = \App\Modules\ServiceRatings\Support\Ratings::ofService((string) $item->getKey()); @endphp
@if ($all['avg'] !== null)<p class="mt-3 text-sm">@include('service_ratings::partials.short', ['figure' => $all]) <span class="text-gray-600">{{ __('service_rating.public.service') }}</span></p>@endif
