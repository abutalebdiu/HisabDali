{{-- One group of HisabDali services (from the module plan, Plan/01). --}}
<div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm transition hover:shadow-md">
    <div class="flex items-center gap-3">
        @include('site.partials.icon-tile', ['emoji' => $group['icon']])
        <h3 class="font-semibold text-gray-900">{{ $group['title'] }}</h3>
    </div>
    <ul class="mt-4 space-y-2 text-sm text-gray-700">
        @foreach ($group['items'] as $service)
            <li class="flex gap-2"><span class="mt-0.5 text-emerald-600">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span><span class="min-w-0 flex-1">{{ $service }}</span></li>
        @endforeach
    </ul>
</div>
