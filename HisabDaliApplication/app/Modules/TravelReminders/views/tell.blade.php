{{-- M44.06 "বলতে হবে" (/panel/travel_reminders/tell): one card for each thing a customer has to be told, with a call button and the text to copy. Needs $items (TellItem), $texts, $more, $done, $works, $set, $used, $empty. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TravelReminders\Models\TravelMessage; use App\Support\Access\Access; use App\Support\Display;
    $sms = (int) $set['sms'] === 1; $full = $sms && ($used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month']);
@endphp
<x-layouts.panel :title="__('travel_reminders.list.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_reminders.list.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('travel_reminders.list.intro') }}</p>
    @include('travel_reminders::partials.nav', ['at' => 'tell'])
    @if ($empty)<p class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ __('travel_reminders.empty_sms') }}</p>
    @elseif ($full)<p class="mb-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('travel_reminders.list.limit') }}</p>@endif

    @if ($items->isEmpty())<p class="card py-8 text-center text-gray-600">{{ __('travel_reminders.list.none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($items as $item)
                @php $booking = $item->booking; $mobile = $item->mobile(); @endphp
                <li class="card !p-4">
                    <div class="flex items-start justify-between gap-2">
                        <p class="min-w-0"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="font-medium hover:underline">{{ $booking->party?->name }}</a><span class="block text-sm text-gray-600">{{ $booking->group->name }} · {{ Display::digits($booking->number()) }}@if ($item->kind === TravelMessage::DUE) · {{ Money::show($item->due) }}@endif</span></p>
                        <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-amber-50 text-amber-900' => $item->days <= 1, 'bg-gray-100 text-gray-800' => $item->days > 1])>{{ __('travel_reminders.kinds.'.$item->kind) }} · {{ $item->days < 1 ? __('travel_reminders.when.today') : ($item->days === 1 ? __('travel_reminders.when.tomorrow') : __('travel_reminders.when.days', ['n' => Display::number($item->days)])) }}</span>
                    </div>
                    @if ($works)
                        <p class="mt-2 select-all rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800" title="{{ __('travel_reminders.list.text') }}">{{ $texts[$item->key()] }}</p>
                        @if ($item->kind === TravelMessage::PAPERS && Access::allows('service.travel.traveller.view'))<p class="mt-2 text-sm"><a href="{{ route('panel.travel_reminders.group', $booking->group_id) }}" class="underline">{{ __('travel_reminders.missing.open') }}</a></p>@endif
                        @if ($mobile === null)<p class="mt-2 text-xs text-rose-700">{{ __('travel_reminders.list.no_mobile') }}</p>
                        @elseif ($item->noSms === 'failed')<p class="mt-2 text-xs text-rose-700">{{ __('travel_reminders.list.failed') }}</p>
                        @elseif ($item->noSms === null && ! $empty && ! $full)<p class="mt-2 text-xs text-emerald-700">{{ __('travel_reminders.list.by_itself') }}</p>
                        @elseif ($sms && in_array($item->noSms, ['not_agreed', 'opted_out', 'no_gather'], true))<p class="mt-2 text-xs text-gray-600">{{ __('travel_reminders.list.'.$item->noSms) }}@if ($item->noSms === 'no_gather' && Access::allows('service.travel.package.manage')) <a href="{{ route('panel.travel_packages.groups.edit', $booking->group_id) }}#gather" class="underline">{{ __('travel_reminders.write_gather') }}</a>@endif</p>@endif
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            @if ($mobile !== null)
                                <a href="tel:{{ $mobile }}" class="btn-primary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('travel_reminders.call') }}</a>
                                @unless ($booking->party?->sms_opt_out)<a href="sms:{{ $mobile }}?body={{ rawurlencode($texts[$item->key()]) }}" class="btn-link">{{ __('travel_reminders.list.own_sms') }}</a>@endunless
                            @endif
                            @foreach ([TravelMessage::TOLD => 'btn-secondary', TravelMessage::LEFT => 'btn-link text-gray-600'] as $state => $class)
                                <form method="POST" action="{{ route('panel.travel_reminders.mark') }}">@csrf<input type="hidden" name="booking" value="{{ $booking->getKey() }}"><input type="hidden" name="kind" value="{{ $item->kind }}"><input type="hidden" name="about" value="{{ $item->about }}"><button type="submit" name="state" value="{{ $state }}" class="{{ $class }}">{{ __('travel_reminders.list.'.$state) }}</button></form>
                            @endforeach
                            @if ($sms && $item->noSms === 'not_agreed')<form method="POST" action="{{ route('panel.travel_reminders.consent', $booking->party_id) }}">@csrf<button type="submit" name="yes" value="1" class="btn-link">{{ __('travel_reminders.list.agree') }}</button></form>@endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($more)<p class="mt-3 text-sm text-gray-600">{{ __('travel_reminders.list.more') }}</p>@endif
    @endif

    @if ($done->isNotEmpty())
        <section class="card mt-6" aria-labelledby="done-title"><h2 id="done-title" class="font-semibold">{{ __('travel_reminders.list.done_title') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($done as $row)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm"><p class="min-w-0"><span class="font-medium">{{ $row->party?->name }}</span> <span class="text-gray-600">{{ $row->booking?->group?->name }} · {{ __('travel_reminders.kinds.'.$row->kind) }} · {{ __('travel_reminders.states.'.$row->state) }}@if ($row->by) · {{ $row->by->name }}@endif</span></p>
                        @if ($works && in_array($row->state, [TravelMessage::TOLD, TravelMessage::LEFT], true))<form method="POST" action="{{ route('panel.travel_reminders.undo', $row) }}">@csrf @method('DELETE')<button type="submit" class="btn-link">{{ __('travel_reminders.list.undo') }}</button></form>@endif</li>
                @endforeach
            </ul></section>
    @endif
</x-layouts.panel>
