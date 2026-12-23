{{--
    M42.06 "আজ কাকে জানাবেন" (/panel/salon_reminders): one card for each
    customer with a call button and the text ready. Needs $items (DueItem),
    $texts (key => text), $more, $done, $running, $canRules, $set, $used,
    $empty. Added by hand (batch 26).
--}}
@php
    use App\Modules\SalonReminders\Models\SalonReminder; use App\Modules\SalonReminders\Support\ReminderWords; use App\Support\Access\Access; use App\Support\Display;
    $sms = (int) $set['sms'] === 1; $full = $sms && ($used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month']);
    $sees = Access::allows('service.salon.customer.view');
@endphp
<x-layouts.panel :title="__('salon_reminders.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_reminders.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_reminders.intro') }}</p>
    @include('salon_reminders::partials.nav', ['at' => 'index'])

    @if ($empty)<p class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ __('salon_reminders.empty_sms') }}</p>
    @elseif ($full)<p class="mb-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('salon_reminders.list.limit') }}</p>@endif

    @if ($items->isEmpty())
        <div class="card py-8 text-center text-gray-600"><p>{{ __($running ? 'salon_reminders.list.none' : 'salon_reminders.list.no_rules') }}</p>
            @if (! $running && $canRules)<a href="{{ route('panel.salon_reminders.rules') }}" class="btn-primary mt-3">{{ __('salon_reminders.list.set_rules') }}</a>@endif</div>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($items as $item)
                <li class="card !p-4">
                    <div class="flex items-start justify-between gap-2">
                        <p class="min-w-0 truncate font-medium">@if ($item->party && $sees)<a href="{{ route('panel.salon_customers.show', $item->party) }}" class="underline decoration-gray-300">{{ $item->name }}</a>@else{{ $item->name }}@endif</p>
                        <span class="shrink-0 rounded-full bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700">{{ __('salon_reminders.kinds.'.$item->kind) }}@if ($item->at) · {{ ReminderWords::time($item->at, app()->getLocale()) }}@endif</span>
                    </div>
                    <p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800">{{ $texts[$item->key] }}</p>
                    @if ($item->mobile === null)<p class="mt-2 text-xs text-rose-700">{{ __('salon_reminders.list.no_mobile') }}</p>
                    @elseif ($item->noSms === 'failed')<p class="mt-2 text-xs text-rose-700">{{ __('salon_reminders.list.sms_failed') }}</p>
                    @elseif ($item->noSms === null && ! $empty && ! $full)<p class="mt-2 text-xs text-emerald-700">{{ __('salon_reminders.list.by_itself') }}</p>
                    @elseif ($sms && in_array($item->noSms, ['not_agreed', 'opted_out'], true))<p class="mt-2 text-xs text-gray-500">{{ __('salon_reminders.list.'.$item->noSms) }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if ($item->mobile !== null)
                            <a href="tel:{{ $item->mobile }}" class="btn-primary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('salon_reminders.list.call') }}</a>
                            @unless ($item->party?->sms_opt_out)<a href="sms:{{ $item->mobile }}?body={{ rawurlencode($texts[$item->key]) }}" class="btn-link">{{ __('salon_reminders.list.own_sms') }}</a>@endunless
                        @endif
                        @foreach ([SalonReminder::TOLD => 'btn-secondary', SalonReminder::LEFT => 'btn-link text-gray-600'] as $state => $class)
                            <form method="POST" action="{{ route('panel.salon_reminders.mark') }}">@csrf<input type="hidden" name="key" value="{{ $item->key }}"><button type="submit" name="state" value="{{ $state }}" class="{{ $class }}">{{ __('salon_reminders.list.'.$state) }}</button></form>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($more > 0)<p class="mt-3 text-sm text-gray-600">{{ __('salon_reminders.list.more', ['n' => Display::number($more)]) }}</p>@endif
    @endif

    @if ($done->isNotEmpty())
        <section class="card mt-6" aria-labelledby="done-title"><h2 id="done-title" class="font-semibold">{{ __('salon_reminders.list.done_title') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($done as $row)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm"><p class="min-w-0"><span class="font-medium">{{ $row->party?->name ?? ($row->appointment?->customer_name ?: __('salon_reminders.list.someone')) }}</span> <span class="text-gray-500">{{ __('salon_reminders.kinds.'.$row->kind) }} · {{ __('salon_reminders.states.'.$row->state) }}@if ($row->by) · {{ $row->by->name }}@endif</span></p>
                        @if (in_array($row->state, [SalonReminder::TOLD, SalonReminder::LEFT], true))<form method="POST" action="{{ route('panel.salon_reminders.undo', $row) }}">@csrf @method('DELETE')<button type="submit" class="btn-link">{{ __('salon_reminders.list.undo') }}</button></form>@endif</li>
                @endforeach
            </ul></section>
    @endif
</x-layouts.panel>
