{{-- M80.05, M80.06 On "my account": messages about ads and saved ads. Added by hand (batch 20). --}}
@php $newAdChats = App\Modules\AdChats\Support\AdChats::unread(auth()->user()); $line = 'flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700'; @endphp
<li><a href="{{ route('account.ad_chats.index') }}" class="{{ $line }}">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5 text-violet-600']) <span class="flex-1">{{ __('ad_chat.title') }}</span>@if ($newAdChats > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('ad_chat.new_count', ['count' => App\Support\Display::number($newAdChats)]) }}</span>@endif</a></li>
<li><a href="{{ route('account.saved_ads') }}" class="{{ $line }}">@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-5 w-5 text-violet-600']) <span class="flex-1">{{ __('ad_chat.saved.title') }}</span></a></li>
@include('safe_deals::partials.account_link')
