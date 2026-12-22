{{-- M80.05 The safety lines of Plan 07 §9 beside every ad and talk. Added by hand (batch 20). --}}
<section class="rounded-2xl border border-amber-200 bg-amber-50 p-4">
    <h2 class="flex items-center gap-2 font-semibold text-amber-900">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5 shrink-0']) {{ __('ads_public.safety.title') }}</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-amber-900">
        @foreach (__('ads_public.safety.tips') as $tip)<li>{{ $tip }}</li>@endforeach
    </ul>
    <a href="{{ route('ads.safety') }}" class="mt-2 inline-block text-sm font-medium text-amber-900 underline">{{ __('ads_public.safety.read') }}</a>
</section>
