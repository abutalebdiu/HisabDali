{{-- One business type as a link to its detail page. --}}
<a href="{{ route('site.type', $type['code']) }}" class="group flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-3 py-3 shadow-sm transition hover:border-emerald-400 hover:shadow-md">
    @include('site.partials.icon-tile', ['emoji' => $type['icon'], 'size' => 'h-10 w-10'])
    <p class="min-w-0 flex-1 text-sm font-medium leading-snug text-gray-800 group-hover:text-emerald-700">{{ \App\Support\Site\SiteContent::label($type) }}@if (($type['status'] ?? 'open') === 'coming')<span class="block text-xs font-normal text-amber-700">{{ __('business_types.coming_soon') }}</span>@endif</p>
    <span class="shrink-0 text-gray-300 group-hover:text-emerald-600">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span>
</a>
