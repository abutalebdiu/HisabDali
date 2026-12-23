{{-- M35.04 Messages from QR pages (/panel/qr_messages). Needs $messages, $tab, $counts, $topic, $code, $codes, $labels, $usual. Added by hand (batch 23). --}}
@php
    use App\Modules\QrMessages\Support\QrMessageSwitch; use App\Support\Access\Access; use App\Support\Display;
    $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); $filtered = $topic !== null || $code !== null;
    $turnOn = ! in_array(true, $usual, true) && Access::allows('core.qr.code.update');
@endphp
<x-layouts.panel :title="__('qr_messages.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('qr_messages.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_messages.panel.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'panel.qr_messages.index', 'statuses' => __('qr_messages.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['topic' => $topic, 'code' => $code?->id]])

    @if ($codes->isNotEmpty())
        <form method="GET" action="{{ route('panel.qr_messages.index') }}" class="mb-4 flex flex-wrap gap-2">
            <input type="hidden" name="status" value="{{ $tab }}">
            <select name="topic" class="input max-w-56" aria-label="{{ __('qr_messages.fields.topic') }}">
                <option value="">{{ __('qr_messages.panel.all_topics') }}</option>
                @foreach (QrMessageSwitch::TOPICS as $t)<option value="{{ $t }}" @selected($topic === $t)>{{ __('qr_messages.topics.'.$t) }}</option>@endforeach
            </select>
            <select name="code" class="input max-w-64" aria-label="{{ __('qr_messages.fields.code') }}">
                <option value="">{{ __('qr_messages.panel.all_codes') }}</option>
                @foreach ($codes as $c)<option value="{{ $c->id }}" @selected($code?->id === $c->id)>{{ $labels[(string) $c->id]['name'] }}@if ($labels[(string) $c->id]['code'] !== '') ({{ $labels[(string) $c->id]['code'] }})@endif</option>@endforeach
            </select>
            <button type="submit" class="btn-secondary">{{ __('qr_messages.panel.filter') }}</button>
            @if ($filtered)<a href="{{ route('panel.qr_messages.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </form>
    @endif

    @if ($messages->isEmpty())
        <div class="card text-gray-600">
            <p>{{ $filtered ? __('ui.no_match') : __($turnOn ? 'qr_messages.panel.empty_off' : 'qr_messages.panel.empty') }}</p>
            @if (! $filtered && $turnOn)<p class="mt-3"><a href="{{ route('panel.qr_codes.usual') }}#messages" class="btn-primary">{{ __('qr_messages.panel.turn_on') }}</a></p>@endif
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($messages as $m)
                <li class="card flex flex-wrap items-center gap-2 text-sm">
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.qr_messages.show', $m->id) }}" @class(['btn-link !px-0', '!font-semibold' => $m->owner_unread > 0])>{{ $m->topicLabel() }}</a>
                        <span class="block break-words text-gray-600">{{ $m->subject_name }} · {{ $time($m->last_at) }}</span></span>
                    @if ($m->owner_unread > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('qr_messages.panel.new') }}</span>@endif
                    @if (! $m->isOpen())<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('qr_messages.states.closed') }}</span>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $messages->links() }}</div>
    @endif
</x-layouts.panel>
