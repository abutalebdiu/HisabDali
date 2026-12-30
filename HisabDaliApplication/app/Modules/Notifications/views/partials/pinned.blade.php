{{-- M26.08 (FR-M26.08-09) Banner of a pinned notice on the first page until it is opened: its title only, no detail. $panel: on the panel's page. Added by hand (batch 49). --}}
@foreach (\App\Modules\Notifications\Support\Notify::pinned(auth()->user()) as $pinnedItem)
    <a href="{{ ($panel ?? false) ? route('panel.notifications.index') : route('account.notices') }}" class="mb-4 flex items-center gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-900">
        @include('site.partials.icon', ['name' => 'bell', 'class' => 'h-5 w-5 shrink-0'])
        <span class="flex-1">{{ $pinnedItem->title }}</span><span class="shrink-0 underline">{{ __('my_notices.pinned_open') }}</span>
    </a>
@endforeach
