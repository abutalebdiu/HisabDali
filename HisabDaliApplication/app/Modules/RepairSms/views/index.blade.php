{{-- M63.03 "কাকে জানাবেন" (/panel/repair_sms): one card for each ticket that is ready, with a call button and the text to copy. Needs $items (WaitingItem), $texts, $key (closure), $more, $done, $works, $set, $used, $empty. Added by hand (batch 38). --}}
@php
    use App\Modules\RepairSms\Models\RepairMessage; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $sms = (int) $set['sms'] === 1; $full = $sms && ($used['day'] >= $set['sms_day'] || $used['month'] >= $set['sms_month']);
@endphp
<x-layouts.panel :title="__('repair_sms.title')">
    @include('repairs::partials.nav', ['at' => 'sms'])
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('repair_sms.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('repair_sms.intro') }}</p>
    @include('repair_sms::partials.nav', ['at' => 'index'])
    @if ($empty)<p class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ __('repair_sms.empty_sms') }}</p>
    @elseif ($full)<p class="mb-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('repair_sms.list.limit') }}</p>@endif

    @if ($items->isEmpty())<p class="card py-8 text-center text-gray-600">{{ __('repair_sms.list.none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($items as $item)
                @php $mobile = $item->mobile(); $text = $texts[$key($item)]; @endphp
                <li class="card !p-4">
                    <div class="flex items-start justify-between gap-2">
                        <p class="min-w-0"><span class="font-medium">{{ $item->ticket->name() }}</span><span class="block text-sm text-gray-600"><a href="{{ route('panel.repairs.show', $item->ticket) }}" class="underline decoration-gray-300">{{ __('repair_sms.list.ticket', ['n' => $item->ticket->number()]) }}</a> · {{ $item->ticket->thing() }}@if ($item->due > 0) · {{ __('repair_sms.list.due', ['sum' => Money::show($item->due)]) }}@endif</span></p>
                        <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => $item->kind === 'ready', 'bg-amber-50 text-amber-900' => $item->kind !== 'ready'])>{{ __('repair_sms.kinds.'.$item->kind) }} · {{ $item->days === 0 ? __('repair_sms.since_today') : __('repair_sms.days', ['n' => Display::number($item->days)]) }}</span>
                    </div>
                    @if ($works)
                        <p class="mt-2 select-all rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800" title="{{ __('repair_sms.list.text') }}">{{ $text }}</p>
                        @if ($mobile === null)<p class="mt-2 text-xs text-rose-700">{{ __('repair_sms.list.no_mobile') }}</p>
                        @elseif ($sms && $item->noSms === 'not_fixed')<p class="mt-2 text-xs text-gray-500">{{ __('repair_sms.list.not_fixed') }}</p>
                        @elseif ($item->noSms === 'failed')<p class="mt-2 text-xs text-rose-700">{{ __('repair_sms.list.failed') }}</p>
                        @elseif ($item->noSms === null && ! $empty && ! $full)<p class="mt-2 text-xs text-emerald-700">{{ __('repair_sms.list.by_itself') }}</p>
                        @elseif ($sms && in_array($item->noSms, ['not_agreed', 'opted_out'], true))<p class="mt-2 text-xs text-gray-500">{{ __('repair_sms.list.'.$item->noSms) }}</p>@endif
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            @if ($mobile !== null)
                                <a href="tel:{{ $mobile }}" class="btn-primary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('repair_sms.list.call') }}</a>
                                @unless ($item->ticket->party?->sms_opt_out)<a href="sms:{{ $mobile }}?body={{ rawurlencode($text) }}" class="btn-link">{{ __('repair_sms.list.own_sms') }}</a>@endunless
                            @endif
                            @foreach ([RepairMessage::TOLD => 'btn-secondary', RepairMessage::LEFT => 'btn-link text-gray-600'] as $state => $class)
                                <form method="POST" action="{{ route('panel.repair_sms.mark') }}">@csrf<input type="hidden" name="ticket" value="{{ $item->ticket->getKey() }}"><input type="hidden" name="kind" value="{{ $item->kind }}"><button type="submit" name="state" value="{{ $state }}" class="{{ $class }}">{{ __('repair_sms.list.'.$state) }}</button></form>
                            @endforeach
                            @if ($sms && $item->noSms === 'not_agreed')<form method="POST" action="{{ route('panel.repair_sms.consent', $item->ticket->party_id) }}">@csrf<button type="submit" name="yes" value="1" class="btn-link">{{ __('repair_sms.list.agree') }}</button></form>@endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($more)<p class="mt-3 text-sm text-gray-600">{{ __('repair_sms.list.more') }}</p>@endif
    @endif

    @if ($done->isNotEmpty())
        <section class="card mt-6" aria-labelledby="done-title"><h2 id="done-title" class="font-semibold">{{ __('repair_sms.list.done_title') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($done as $row)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm"><p class="min-w-0"><span class="font-medium">{{ $row->ticket?->name() }}</span> <span class="text-gray-500">{{ __('repair_sms.kinds.'.$row->kind) }} · {{ __('repair_sms.states.'.$row->state) }}@if ($row->by) · {{ $row->by->name }}@endif</span></p>
                        @if ($works && in_array($row->state, [RepairMessage::TOLD, RepairMessage::LEFT], true))<form method="POST" action="{{ route('panel.repair_sms.undo', $row) }}">@csrf @method('DELETE')<button type="submit" class="btn-link">{{ __('repair_sms.list.undo') }}</button></form>@endif</li>
                @endforeach
            </ul></section>
    @endif
</x-layouts.panel>
