{{-- M22.02 A buyer's notices (/account/notices). Needs $notices, $unread. Added by hand (batch 17). --}}
@php use App\Support\Display; $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<x-layouts.site :title="__('my_notices.title')">
    @include('site.partials.page-head', ['heading' => __('my_notices.title'), 'intro' => __('my_notices.intro'), 'parent' => [__('account.menu'), route('account.home')]])

    <section class="mx-auto max-w-3xl space-y-4 px-4 py-8">
        @include('area_messages::partials.person', ['class' => 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'])
        @if ($unread > 0)<form method="POST" action="{{ route('account.notices.read_all') }}">@csrf<button type="submit" class="btn-secondary h-10">{{ __('my_notices.read_all') }}</button></form>@endif
        @if ($notices->isEmpty())
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('my_notices.empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                @foreach ($notices as $notice)
                    <li><a href="{{ route('account.notices.open', $notice->id) }}" @class(['block px-5 py-4 text-sm hover:bg-gray-50', 'bg-emerald-50' => ! $notice->isRead() && ! $notice->isPinned(), 'bg-amber-50' => $notice->isPinned()])>
                        <span @class(['block text-gray-900', 'font-semibold' => ! $notice->isRead()])>{{ $notice->title }}@if (! $notice->isRead()) <span class="ml-1 rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-medium text-white">{{ __('my_notices.new') }}</span>@endif</span>
                        <span class="mt-0.5 block whitespace-pre-line break-words text-gray-700">{{ $notice->body }}</span>@if ($notice->isPinned())<span class="mt-2 inline-block font-medium text-emerald-700">{{ __('my_notices.pinned_read') }}</span>@endif <span class="mt-0.5 block text-xs text-gray-500">{{ $time($notice->created_at) }}</span></a></li>
                @endforeach
            </ul>
            {{ $notices->links() }}
        @endif
    </section>
</x-layouts.site>
