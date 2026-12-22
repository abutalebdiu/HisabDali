{{-- M22.05 One message: how it looks, whom it reaches and what it costs, the steps, the figures. Added by hand (batch 18). --}}
@php
    use App\Modules\AreaMessages\Models\AreaMessage; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $time = fn ($at) => $at === null ? '' : Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $me = (string) auth('admin')->id();
    $own = in_array($me, [(string) $message->created_by, (string) $message->written_by, (string) $message->asked_by], true);
    $mayApprove = Access::allows('admin.area_message.approve');
    $mayWrite = Access::allows('admin.area_message.write');
    $steps = match ($message->state) { AreaMessage::ASKED => ['reject', 'cancel'], AreaMessage::APPROVED => ['cancel'], AreaMessage::SENDING => ['stop'], AreaMessage::STOPPED => ['cancel'], default => [] };
@endphp
<x-layouts.admin :title="$message->title_bn">
    @include('area_messages::partials.nav', ['active' => 'list'])
    <a href="{{ route('admin.area_messages.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('area_messages.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $message->text('title', app()->getLocale()) }} @include('area_messages::partials.state', ['message' => $message])</h1>
    @if ($message->reason)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('area_messages.fields.reason') }}: {{ $message->reason }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <h2 class="mb-3 font-semibold">{{ __('area_messages.looks') }}</h2>
                @foreach (['bn', 'en'] as $locale)
                    @if ($locale === 'bn' || $message->body_en)
                        <div class="mb-3 rounded-lg border border-gray-200 p-3 text-sm" lang="{{ $locale }}">
                            <p class="font-semibold">{{ $message->text('title', $locale) }}</p>
                            <p class="mt-1 whitespace-pre-line break-words text-gray-700">{{ $message->text('body', $locale) }}</p>
                        </div>
                    @endif
                @endforeach
                @if ($message->link)<p class="text-sm">{{ __('area_messages.fields.link') }}: <a href="{{ url($message->link) }}" target="_blank" rel="noopener" class="font-mono text-indigo-700 hover:underline">{{ $message->link }}</a></p>@endif
                @if ($message->by_sms)
                    <h3 class="mt-4 mb-2 text-sm font-semibold">{{ __('area_messages.sms') }}</h3>
                    @foreach (array_filter(['bn' => $message->sms_bn, 'en' => $message->sms_en]) as $locale => $sms)
                        <p class="mb-2 whitespace-pre-line break-words rounded-lg bg-gray-50 p-3 text-sm" lang="{{ $locale }}">{{ $sms }} <span class="block text-xs text-gray-500">{{ __('area_messages.parts', ['count' => Display::number(App\Modules\Sms\Support\SmsText::segments($sms))]) }}</span></p>
                    @endforeach
                @endif
            </section>

            @if ($count !== null)
                <section class="card text-sm">
                    <h2 class="mb-2 font-semibold">{{ __('area_messages.reach.title') }}</h2>
                    <p class="text-2xl font-semibold">{{ __('area_messages.reach.people', ['count' => Display::number($count['people'])]) }}</p>
                    @if ($message->by_sms)
                        <p class="mt-2">{{ __('area_messages.reach.sms', ['count' => Display::number($count['sms']), 'parts' => Display::number($count['parts'])]) }}</p>
                        <p class="font-semibold">{{ __('area_messages.reach.cost', ['amount' => Money::show(intdiv($count['cost_e4'] + 99, 100))]) }}</p>
                        <p class="help">{{ __('area_messages.reach.left', ['count' => Display::number($smsLeft)]) }}</p>
                        @unless ($smsOn)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('area_messages.errors.sms_off') }}</p>@endunless
                    @endif
                    <p class="help mt-2">{{ __('area_messages.reach.help') }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($message->isEditable() && $mayWrite)
                            <a href="{{ route('admin.area_messages.edit', $message) }}" class="btn-secondary">{{ __('ui.edit') }}</a>
                            <form method="POST" action="{{ route('admin.area_messages.ask', $message) }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('area_messages.actions.ask') }}</button></form>
                            <form method="POST" action="{{ route('admin.area_messages.destroy', $message) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-rose-700">{{ __('ui.delete') }}</button></form>
                        @endif
                        @if ($message->state === AreaMessage::ASKED && $mayApprove)
                            @if ($own)<p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('area_messages.errors.own') }}</p>
                            @else<form method="POST" action="{{ route('admin.area_messages.approve', $message) }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('area_messages.actions.approve') }}</button></form>@endif
                        @endif
                    </div>
                </section>
            @endif

            @if ($figures !== null)
                <section class="card">
                    <h2 class="mb-3 font-semibold">{{ __('area_messages.figures.title') }}</h2>
                    <div class="grid grid-cols-2 gap-3 text-center sm:grid-cols-4">
                        @foreach (['people', 'reached', 'read', 'waiting', 'failed', 'skipped'] as $key)
                            <div class="rounded-lg bg-gray-50 p-3"><p class="text-xl font-semibold">{{ Display::number($figures[$key]) }}</p><p class="text-xs text-gray-600">{{ __('area_messages.figures.'.$key) }}</p></div>
                        @endforeach
                        @if ($message->by_sms)
                            @foreach (['sms', 'sms_parts', 'sms_waiting', 'sms_failed'] as $key)
                                <div class="rounded-lg bg-gray-50 p-3"><p class="text-xl font-semibold">{{ Display::number($figures[$key]) }}</p><p class="text-xs text-gray-600">{{ __('area_messages.figures.'.$key) }}</p></div>
                            @endforeach
                        @endif
                    </div>
                </section>
            @endif

            @if ($mayApprove && $message->state === AreaMessage::STOPPED)
                <form method="POST" action="{{ route('admin.area_messages.go_on', $message) }}" class="card">@csrf<p class="mb-3 text-sm text-gray-600">{{ __('area_messages.help.go_on') }}</p><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('area_messages.actions.go_on') }}</button></form>
            @endif
            @if ($mayApprove)
                @foreach ($steps as $step)
                    <form method="POST" action="{{ route('admin.area_messages.'.$step, $message) }}" class="card" novalidate>
                        @csrf
                        <h2 class="font-semibold">{{ __('area_messages.actions.'.$step) }}</h2>
                        <p class="mt-1 mb-3 text-sm text-gray-600">{{ __('area_messages.help.'.$step) }}</p>
                        <x-form.text name="reason" id="reason_{{ $step }}" :label="__('area_messages.fields.reason')" required maxlength="200" />
                        <button type="submit" class="btn-secondary mt-3">{{ __('area_messages.actions.'.$step) }}</button>
                    </form>
                @endforeach
            @endif
        </div>

        <aside class="space-y-4">
            <section class="card">
                <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-500">{{ __('area_messages.fields.kind') }}</dt><dd>{{ __('area_messages.kinds.'.$message->kind) }}</dd>
                    <dt class="text-gray-500">{{ __('area_messages.fields.place') }}</dt><dd>{{ $message->placeLabel() }}</dd>
                    <dt class="text-gray-500">{{ __('area_messages.fields.who') }}</dt><dd>{{ __('area_messages.whos.'.$message->who) }}@if ($types->isNotEmpty())<span class="block text-xs text-gray-600">{{ $types->map(fn ($t) => $t->label())->join(', ') }}</span>@endif</dd>
                    <dt class="text-gray-500">{{ __('area_messages.when') }}</dt><dd>{{ $message->send_at ? $time($message->send_at) : __('area_messages.at_once') }}</dd>
                    <dt class="text-gray-500">{{ __('area_messages.people.writer') }}</dt><dd>{{ $message->writer?->name }}</dd>
                    @if ($message->approver)<dt class="text-gray-500">{{ __('area_messages.people.approver') }}</dt><dd>{{ $message->approver->name }}<span class="block text-xs text-gray-500">{{ $time($message->approved_at) }}</span></dd>@endif
                    @if ($message->started_at)<dt class="text-gray-500">{{ __('area_messages.people.started') }}</dt><dd>{{ $time($message->started_at) }}</dd>@endif
                    @if ($message->finished_at)<dt class="text-gray-500">{{ __('area_messages.people.finished') }}</dt><dd>{{ $time($message->finished_at) }}</dd>@endif
                </dl>
            </section>
            <section class="card text-sm">
                <h2 class="mb-2 font-semibold">{{ __('area_messages.history') }}</h2>
                <ul class="space-y-2">
                    @foreach ($history as $row)<li>{{ $row->summary }}<span class="block text-xs text-gray-500">{{ $row->actor_name }} · {{ $time($row->created_at) }}</span></li>@endforeach
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.admin>
