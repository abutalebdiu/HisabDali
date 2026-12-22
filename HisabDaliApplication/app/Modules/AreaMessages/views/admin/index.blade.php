{{-- M22.05 Messages to a place (/admin/area_messages). Added by hand (batch 18). --}}
@php use App\Support\Display; $time = fn ($at) => $at === null ? '' : Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<x-layouts.admin :title="__('area_messages.title')">
    @include('area_messages::partials.nav', ['active' => 'list'])
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">{{ __('area_messages.title') }}</h1>
        @allowed('admin.area_message.write')<a href="{{ route('admin.area_messages.place') }}" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">+ {{ __('area_messages.nav.create') }}</a>@endallowed
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('area_messages.intro') }}</p>

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('area_messages.title') }}">
        @foreach (['' => array_sum($counts)] + $counts as $key => $n)
            <a href="{{ route('admin.area_messages.index', array_filter(['state' => $key, 'q' => $search])) }}" @if ($state === $key) aria-current="page" @endif
               @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $state === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $state !== $key])>{{ $key === '' ? __('area_messages.all') : __('area_messages.states.'.$key) }} ({{ Display::number($n) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('admin.area_messages.index') }}" class="mb-4 flex gap-2" role="search">
        @if ($state !== '')<input type="hidden" name="state" value="{{ $state }}">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('area_messages.empty') }}</p>
    @else
        <ul class="space-y-2">
            @foreach ($rows as $message)
                <li class="card !p-3 flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.area_messages.show', $message) }}" class="font-medium text-gray-900 hover:underline">{{ $message->text('title', app()->getLocale()) }}</a>
                        <p class="text-xs text-gray-600">{{ __('area_messages.kinds.'.$message->kind) }} · {{ $message->placeLabel() }} · {{ __('area_messages.whos.'.$message->who) }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1 text-xs text-gray-600">
                        @include('area_messages::partials.state', ['message' => $message])
                        <span>{{ $time($message->finished_at ?? $message->started_at ?? $message->send_at ?? $message->created_at) }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
