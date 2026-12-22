{{-- M36.05 The message, what it costs and the last yes. Added by hand (batch 15). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('dues_assist.preview.title')">
    <a href="{{ route('panel.dues_first.show', $party) }}" class="btn-link !px-0 text-sm">← {{ $party->name }}</a>
    <h1 class="text-xl font-semibold mt-1 mb-3">{{ __('dues_assist.preview.title') }}</h1>
    @if ($changed)<p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 mb-4" role="alert">{{ __('parties.reminder.cost_changed') }}</p>@endif
    <section class="card max-w-2xl">
        <p class="text-sm text-gray-600">{{ $party->name }} · {{ Display::digits((string) preg_replace('/^\+88/', '', (string) $party->mobile)) }}</p>
        <p class="mt-2 rounded-lg bg-gray-50 p-3 whitespace-pre-line">{{ $message }}</p>
        <p class="mt-3 font-medium">{{ __('dues_assist.preview.cost', ['segments' => Display::number($cost['segments'])]) }}</p>
        <p class="text-sm text-gray-600">{{ __('parties.reminder.balance_now', ['balance' => Display::number($cost['balance'])]) }}</p>
        @unless ($cost['enough'])<p class="text-sm text-amber-800">{{ __('parties.reminder.no_balance') }}</p>@endunless
        <form method="POST" action="{{ route('panel.dues_first.send', $party) }}" class="mt-4 space-y-3">
            @csrf
            <input type="hidden" name="message" value="{{ $message }}">
            <input type="hidden" name="due_seen" value="{{ $row['due'] }}">
            <input type="hidden" name="cost_seen" value="{{ $cost['segments'] }}">
            @if ($again)
                <label class="flex items-start gap-2 text-sm text-amber-900"><input type="checkbox" name="again" value="1" class="mt-1" required> {{ $row['reminded_days'] === 0 ? __('dues_assist.preview.again_today') : __('dues_assist.preview.again', ['days' => Display::number($row['reminded_days'])]) }}</label>
            @endif
            <div class="flex gap-2">
                <button type="submit" class="btn-primary" @disabled(! $cost['enough'])>{{ __('dues_assist.preview.send') }}</button>
                <a href="{{ route('panel.dues_first.show', $party) }}" class="btn-secondary">{{ __('dues_assist.preview.change') }}</a>
            </div>
        </form>
    </section>
</x-layouts.panel>
