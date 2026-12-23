{{-- M80.15 On "my account": opinions about ads, mine and about me. Added by hand (batch 24). --}}
<li><a href="{{ route('account.ad_ratings.index') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-5 w-5 text-violet-600']) <span class="flex-1">{{ __('ad_rating.mine.title') }}</span></a></li>
