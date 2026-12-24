{{-- M49.06 Call people: words to copy, a paper for the board, who is called, SMS. Needs $meeting, $text, $total, $names, $most, $rows, $sms, $open, $may, $consents. Added by hand (batch 31). --}}
@php use App\Modules\Committees\Support\Posts; use App\Support\Display; $m = $meeting; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $can = $sms ? $rows->whereNull('block')->count() : 0; @endphp
<x-layouts.panel :title="$w('buttons.call')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.meetings.show', $m) }}" class="btn-link !px-0">← {{ $m->label() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('buttons.call') }}</h1>
    <section class="card mb-4 max-w-2xl">@include('coop_savings::partials.copy', ['id' => 'notice', 'text' => $text])<a href="{{ route('panel.meetings.call.print', $m) }}" class="btn-secondary mt-2">{{ $w('call.print') }}</a></section>
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('call.sms') }}</h2>
        @if (! $consents)<p class="text-sm text-gray-600">{{ $w('call.no_consents') }}</p>
        @elseif (! $sms)<p class="text-sm text-gray-600">{{ $w('call.sms_off') }}@if ($may) <a href="{{ route('panel.meetings.settings') }}" class="underline">{{ $w('settings.title') }}</a>@endif</p>
        @elseif (! $open)<p class="text-sm text-gray-600">{{ $w('errors.sms_past') }}</p>
        @elseif ($can === 0)<p class="text-sm text-gray-600">{{ $w('errors.sms_nobody') }}</p>
        @elseif ($may)<p class="text-sm text-gray-700">{{ $w('call.sms_help', ['n' => Display::number($can)]) }}</p><form method="POST" action="{{ route('panel.meetings.sms', $m) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ $w('call.sms_see') }}</button></form>@endif
        @error('form')<p class="error">{{ $message }}</p>@enderror</section>
    <section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('call.who') }} ({{ Display::number($total) }})</h2>
        @if (! $names && $total > 0)<p class="text-sm text-gray-600">{{ $w('call.names_hidden') }}</p>
        @elseif ($rows->isEmpty())<p class="text-sm text-gray-600">{{ $w('call.nobody') }}</p>
        @else<ol class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($rows->take($most) as $r)<li class="flex justify-between gap-3 py-2"><span>{{ $r->party->name }}@if ($r->post) <span class="text-gray-600">({{ Posts::label($r->post) }})</span>@endif</span>@if ($sms && $r->block)<span class="shrink-0 text-gray-500">{{ $w('block.'.$r->block) }}</span>@endif</li>@endforeach</ol>
            @if ($total > $most)<p class="help">{{ $w('call.more', ['n' => Display::number($total - $most)]) }}</p>@endif @endif</section>
</x-layouts.panel>
