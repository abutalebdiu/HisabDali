{{-- M38.01 One driver on one vehicle: the amount now, a change from a day on, stopping, and what it was before (/panel/daily_targets/{target}). Needs $target, $history, $label, $today, $tomorrow. Added by hand (batch 21). --}}
@php use App\Models\Schedule; use App\Modules\DailyDeposits\Support\DayList; use App\Modules\DailyDeposits\Support\Targets; use App\Support\Access\Access; use App\Support\Display; $fields = (array) $target->getAttribute('attributes'); $over = $target->ends_on !== null && $target->ends_on->toDateString() < $today; @endphp
<x-layouts.panel :title="$target->title">
    <a href="{{ route('panel.daily_targets.index') }}" class="btn-link !px-0">← {{ __('daily_targets.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $target->party?->name }}: {{ DayList::targetText(Targets::mode($target), $target->amount_paisa) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $label }}@if (Targets::shift($target) !== 'full') · {{ __('daily_deposits.shifts.'.Targets::shift($target)) }}@endif · {{ __('daily_targets.since', ['day' => Display::date($target->starts_on)]) }}@if ($target->ends_on) · {{ __('daily_targets.until', ['day' => Display::date($target->ends_on)]) }}@endif
        @if (($fields['driver_id'] ?? null) && Access::allows('transport.collection.deposit.view')) · <a href="{{ route('panel.daily_deposits.driver', $fields['driver_id']) }}" class="btn-link !px-0">{{ __('daily_deposits.driver_book') }}</a>@endif</p>

    <div class="grid max-w-5xl gap-4 lg:grid-cols-2">
        @if (Access::allows('transport.collection.target.manage'))
            <form method="POST" action="{{ route('panel.daily_targets.update', $target) }}" class="card space-y-4" novalidate aria-labelledby="change-title">
                @csrf @method('PUT')
                <div><h2 id="change-title" class="font-semibold">{{ __('daily_targets.change') }}</h2><p class="text-sm text-gray-600">{{ __('daily_targets.change_help') }}</p></div>
                @include('daily_deposits::targets._form', ['mode' => Targets::mode($target), 'amount' => $target->amount_paisa, 'days' => Targets::weekdays($target), 'from' => $tomorrow])
                <button type="submit" class="btn-primary">{{ __('daily_targets.change') }}</button>
            </form>
        @endif
        <div class="space-y-4">
            <section class="card" aria-labelledby="history-title">
                <h2 id="history-title" class="mb-2 font-semibold">{{ __('daily_targets.history') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($history as $h)
                        <li class="flex justify-between gap-3 py-2"><span>{{ Display::date($h->starts_on) }} → {{ $h->ends_on ? Display::date($h->ends_on) : __('daily_targets.going') }}@if (count(Targets::weekdays($h)) < 7)<span class="block text-xs text-gray-500">{{ collect(Targets::weekdays($h))->map(fn ($d) => __('daily_deposits.week.'.$d))->join(', ') }}</span>@endif<span class="block text-xs text-gray-500">{{ $h->creator?->name }}</span></span><span class="font-medium">{{ DayList::targetText(Targets::mode($h), $h->amount_paisa) }}</span></li>
                    @endforeach
                </ul>
            </section>
            @if (Access::allows('transport.collection.target.manage') && ! $over)
                <section class="card" aria-labelledby="stop-title">
                    <h2 id="stop-title" class="font-semibold">{{ __('daily_targets.stop') }}</h2>
                    <p class="mb-3 text-sm text-gray-600">{{ __('daily_targets.stop_help') }}</p>
                    <form method="POST" action="{{ route('panel.daily_targets.stop', $target) }}" class="flex flex-wrap items-end gap-3" novalidate>
                        @csrf
                        <x-form.date name="stop_from" :label="__('daily_targets.fields.stop_from')" :value="$tomorrow" required />
                        <button type="submit" class="btn-danger">{{ __('daily_targets.stop') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-layouts.panel>
