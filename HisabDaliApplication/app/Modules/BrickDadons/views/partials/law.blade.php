{{-- M72.03 What the law says about money given ahead, in plain words with its sources. Added by hand (batch 42). --}}
<section class="card max-w-3xl text-sm text-gray-700">
    <h2 class="font-semibold text-gray-900">{{ __('brick_dadons.law.title') }}</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5">@foreach (['loan', 'wage', 'free', 'debt'] as $k)<li>{{ __('brick_dadons.law.'.$k) }}</li>@endforeach</ul>
    <p class="mt-2 font-medium">{{ __('brick_dadons.law.lawyer') }}</p>
    <p class="mt-2 text-xs text-gray-500">{{ __('brick_dadons.law.sources') }}: @foreach (['s2', 's3', 's4'] as $k){{ __('brick_dadons.law.'.$k) }}@if (! $loop->last); @endif @endforeach</p>
</section>
