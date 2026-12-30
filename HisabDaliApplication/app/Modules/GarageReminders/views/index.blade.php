{{-- M84.05 "পরের সার্ভিস" (/panel/garage_reminders): this week, this month, passed, by km, and what is closed. Needs $rows, $tab, $today, $counts, $meters (vehicle id => km, day), $works, $items (reminder id => SmsItem), $texts, $empty. Added by hand (batch 47). --}}
@php use App\Modules\GarageReminders\Controllers\GarageReminderController; use App\Support\Display; @endphp
<x-layouts.panel :title="__('garage_reminders.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('garage_reminders.title') }}</h1>
        @if ($works)<a href="{{ route('panel.garage_reminders.create') }}" class="btn-primary">+ {{ __('garage_reminders.new') }}</a>@endif
    </div>
    @include('garage_reminders::partials.nav', ['at' => 'days'])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('garage_reminders.intro') }}</p>
    @if ($empty)<p class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ __('garage_sms.empty') }}</p>@endif
    <p class="mb-3 flex flex-wrap gap-4 text-sm">@foreach (GarageReminderController::TABS as $one)<a href="{{ route('panel.garage_reminders.index', ['tab' => $one]) }}" @class(['py-1', 'font-semibold' => $one === $tab, 'underline' => $one !== $tab])>{{ __('garage_reminders.tabs.'.$one) }}@if (($counts[$one] ?? 0) > 0) ({{ Display::number($counts[$one]) }})@endif</a>@endforeach</p>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('garage_reminders.none.'.$tab) }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($rows as $row)
                <li class="card !p-4 text-sm">
                    <div class="flex items-start justify-between gap-2">
                        <p class="min-w-0"><a href="{{ route('panel.garage_reminders.show', $row) }}" class="text-base font-semibold underline decoration-gray-300">{{ $row->vehicle->label() }}</a><span class="block text-gray-600">{{ $row->vehicle->party?->name }}</span></p>
                        @if ($row->isOpen() && $row->look_on !== null)<span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-amber-50 text-amber-900' => $row->look_on->toDateString() < $today, 'bg-emerald-50 text-emerald-800' => $row->look_on->toDateString() === $today, 'bg-gray-100 text-gray-700' => $row->look_on->toDateString() > $today])>{{ $row->look_on->toDateString() === $today ? __('garage_reminders.today') : ($row->isGuess() ? '~ ' : '').Display::date($row->look_on) }}</span>
                        @elseif (! $row->isOpen())<span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('garage_reminders.states.'.$row->state) }}</span>@endif
                    </div>
                    <p class="mt-1 font-medium">{{ $row->work }}</p>
                    @include('garage_reminders::partials.when', ['last' => $meters[(string) $row->vehicle_id] ?? null])
                    @if ($works && ($item = $items->get((string) $row->getKey())) !== null)@include('garage_reminders::partials.tell', ['item' => $item, 'text' => $texts->get((string) $row->getKey())])@endif
                    @if ($works && $row->isOpen())<form method="POST" action="{{ route('panel.garage_reminders.close', $row) }}" class="mt-2 flex flex-wrap gap-2">@csrf<button type="submit" name="state" value="done" class="btn-link !px-0">{{ __('garage_reminders.list.done') }}</button><button type="submit" name="state" value="dropped" class="btn-link text-gray-600">{{ __('garage_reminders.list.drop') }}</button></form>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
        @if ($tab !== 'closed')<p class="help mt-3 max-w-3xl">{{ __('garage_reminders.guess_help') }}</p>@endif
    @endif
</x-layouts.panel>
