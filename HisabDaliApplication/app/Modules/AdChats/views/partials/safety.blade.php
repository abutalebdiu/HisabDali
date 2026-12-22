{{-- M80.06 The safety lines of Plan 07 §9 on top of every talk. Added by hand (batch 20). --}}
<section class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
    <h2 class="flex items-center gap-2 font-semibold">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5']) {{ __('ad_chat.safety.title') }}</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5">@foreach (__('ad_chat.safety.lines') as $line)<li>{{ $line }}</li>@endforeach</ul>
    <a href="{{ route('ads.safety') }}" class="mt-2 inline-block font-medium underline">{{ __('ad_chat.safety.more') }}</a>
</section>
