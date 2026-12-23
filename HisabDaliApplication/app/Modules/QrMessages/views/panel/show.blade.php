{{-- M35.04 One message (/panel/qr_messages/{message}). Needs $message, $lines, $record (address or null), $blocked, $report, $duties (or null). Added by hand (batch 23). --}}
@php
    use App\Modules\QrMessages\Support\QrMessageSettings as S; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('core.qr.message.manage'); $day = fn ($at) => Display::date($at?->copy()->timezone('Asia/Dhaka')); $most = ((array) S::get('answer'))[1];
@endphp
<x-layouts.panel :title="$message->topicLabel()">
    <a href="{{ route('panel.qr_messages.index') }}" class="btn-link !px-0">← {{ __('qr_messages.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ $message->topicLabel() }}</h1>
    <p class="mb-4 break-words text-sm text-gray-600">{{ $message->subject_name }} · {{ $message->number }} · {{ $message->isOpen() ? __('qr_messages.states.open') : __('qr_messages.states.closed') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            @include('qr_messages::partials.lines', ['photoRoute' => 'panel.qr_messages.photo'])
            @if (! $message->isOpen())
                <p class="mt-4 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ $blocked ? __('qr_messages.panel.blocked_text') : __($message->closed_by === null && $report?->result !== 'stopped' ? 'qr_messages.panel.closed_self' : 'qr_messages.panel.closed_text', ['date' => $day($message->closed_at)]) }}
                    <span class="block text-xs text-gray-500">{{ __('qr_messages.panel.gone_on', ['months' => Display::number((int) S::get('keep_months'))]) }}</span></p>
            @elseif ($may)
                <form method="POST" action="{{ route('panel.qr_messages.answer', $message->id) }}" class="mt-5 space-y-3 border-t border-gray-100 pt-5" novalidate>
                    @csrf
                    <x-form.textarea name="body" :label="__('qr_messages.panel.answer')" :help="__('qr_messages.panel.answer_help')" maxlength="{{ $most }}" required />
                    <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('qr_messages.panel.send') }}</button>
                </form>
            @endif
        </section>
        <aside class="space-y-4 text-sm">
            <section class="card">
                <dl class="space-y-2">
                    <div><dt class="text-gray-500">{{ __('qr_messages.panel.about') }}</dt><dd class="font-medium">@if ($record)<a href="{{ $record }}" class="text-emerald-700 hover:underline">{{ $message->subject_name }}</a>@else{{ $message->subject_name }}@endif</dd></div>
                    <div><dt class="text-gray-500">{{ __('qr_messages.panel.when') }}</dt><dd>{{ $day($message->created_at) }}</dd></div>
                    @if ($message->happened_on)<div><dt class="text-gray-500">{{ __('qr_messages.panel.happened_on') }}</dt><dd>{{ Display::date($message->happened_on) }}</dd></div>@endif
                    @if ($message->mobile)<div><dt class="text-gray-500">{{ __('qr_messages.panel.callback') }}</dt><dd><a href="tel:{{ $message->mobile }}" class="font-medium text-emerald-700 hover:underline">{{ Display::digits(str_replace('+88', '', $message->mobile)) }}</a><span class="block text-xs text-gray-500">{{ __('qr_messages.panel.callback_help') }}</span></dd></div>@endif
                </dl>
                <p class="mt-3 text-xs text-gray-500">{{ __('qr_messages.panel.hidden') }}</p>
            </section>
            @if ($duties !== null)
                <section class="card">
                    <h2 class="font-semibold">{{ __('qr_messages.panel.duty') }}</h2>
                    @if ($duties === [])
                        <p class="mt-1 text-gray-600">{{ __('qr_messages.panel.duty_none') }}</p>
                    @else
                        <ul class="mt-1 space-y-1">@foreach ($duties as $d)<li>@if ($d['url'])<a href="{{ $d['url'] }}" class="font-medium text-emerald-700 hover:underline">{{ $d['name'] }}</a>@else<span class="font-medium">{{ $d['name'] }}</span>@endif<span class="text-gray-600"> · {{ $d['night_before'] ? __('qr_messages.panel.night_before') : $d['shift'] }}</span></li>@endforeach</ul>
                        <p class="help">{{ __('qr_messages.panel.duty_help') }}</p>
                    @endif
                </section>
            @endif
            @if ($may)
                <section class="card space-y-4">
                    @if ($blocked)
                        <form method="POST" action="{{ route('panel.qr_messages.unblock', $message->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('qr_messages.panel.unblock') }}</button></form>
                    @else
                        @if ($message->isOpen())
                            <form method="POST" action="{{ route('panel.qr_messages.close', $message->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('qr_messages.panel.close') }}</button><p class="help">{{ __('qr_messages.panel.close_help') }}</p></form>
                        @else
                            <form method="POST" action="{{ route('panel.qr_messages.reopen', $message->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('qr_messages.panel.reopen') }}</button></form>
                        @endif
                        <form method="POST" action="{{ route('panel.qr_messages.block', $message->id) }}">@csrf<button type="submit" class="btn-secondary !text-red-700">{{ __('qr_messages.panel.block') }}</button><p class="help">{{ __('qr_messages.panel.block_help') }}</p></form>
                    @endif
                    @if ($report?->isOpen())
                        <p class="rounded-xl bg-amber-50 px-4 py-3 text-amber-900">{{ __('qr_messages.panel.report_waits') }}</p>
                    @else
                        @if ($report !== null)<p class="rounded-xl bg-gray-50 px-4 py-3 text-gray-700">{{ __('qr_messages.panel.decided', ['result' => __('qr_messages.results.'.$report->result)]) }}<span class="mt-1 block break-words">{{ $report->answer }}</span></p>@endif
                        <details @if ($errors->has('reason') || $errors->has('note')) open @endif>
                            <summary class="cursor-pointer font-medium text-gray-700">{{ __('qr_messages.panel.report') }}</summary>
                            <form method="POST" action="{{ route('panel.qr_messages.report', $message->id) }}" class="mt-3 space-y-3" novalidate>
                                @csrf
                                <p class="text-gray-600">{{ __('qr_messages.panel.report_help') }}</p>
                                <x-form.select name="reason" :label="__('qr_messages.fields.reason')" :options="__('qr_messages.reasons')" required />
                                <x-form.textarea name="note" :label="__('qr_messages.fields.note')" maxlength="500" />
                                <button type="submit" class="btn-primary">{{ __('qr_messages.panel.report_send') }}</button>
                            </form>
                        </details>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</x-layouts.panel>
