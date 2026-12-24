{{-- M49.06 Before the call goes by SMS: the words, to how many, what it takes. Needs $meeting, $pick, $cost, $text. Added by hand (batch 31). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); @endphp
<x-layouts.panel :title="$w('call.sms')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('call.sms') }}: {{ $meeting->label() }}</h1>
    <form method="POST" action="{{ route('panel.meetings.sms', $meeting) }}" class="card max-w-xl space-y-3 text-sm" novalidate>@csrf<input type="hidden" name="yes" value="1"><input type="hidden" name="parts" value="{{ $cost['segments'] }}">
        <p>{{ $w('sms.cost', ['n' => Display::number($cost['count']), 'parts' => Display::number($cost['segments']), 'balance' => Display::number($cost['balance'])]) }}</p>
        <p class="rounded-lg bg-gray-50 p-3">{{ $text }}</p>
        <p class="text-gray-700">{{ $pick->map(fn ($r) => $r->party->name)->implode(', ') }}</p>
        @if ($cost['enough'])<button type="submit" class="btn-primary">{{ $w('sms.yes', ['n' => Display::number($cost['count'])]) }}</button>@else<p class="alert-error" role="alert">{{ $w('errors.sms_balance') }}</p>@endif
        <a href="{{ route('panel.meetings.call', $meeting) }}" class="btn-link">{{ __('ui.cancel') }}</a>
    </form>
</x-layouts.panel>
