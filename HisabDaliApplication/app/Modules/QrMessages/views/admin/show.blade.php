{{-- M35.04 One reported QR message for HisabDali, only to read. Needs $message, $lines, $reports, $block. Added by hand (batch 23). --}}
@php use App\Support\Access\Access; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('qr_messages.singular').' '.$message->number">
    <a href="{{ route('admin.qr_messages.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('qr_messages.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $message->topicLabel() }} · {{ $message->business?->name }}</h1>
    <p class="mb-4 break-words text-sm text-gray-600">{{ $message->number }} · {{ $message->subject_name }} · <a href="{{ route('admin.qr_codes.show', $message->qr_code_id) }}" class="text-indigo-700 hover:underline">{{ __('qr_messages.admin.see_code') }}</a> · {{ __('qr_messages.admin.written') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            @include('qr_messages::partials.lines', ['photoRoute' => 'admin.qr_messages.photo'])
        </section>
        <aside class="space-y-4 text-sm">
            <section class="card">
                <h2 class="font-semibold">{{ __('qr_messages.admin.sender') }}</h2>
                <p class="mt-1">@if ($message->person === null){{ __('qr_messages.admin.sender_none') }}@elseif (Access::allows('admin.user.view'))<a href="{{ route('admin.users.show', $message->person->id) }}" class="text-indigo-700 hover:underline">{{ $message->person->name }}</a>@else{{ $message->person->name }}@endif</p>
                <p class="help">{{ __('qr_messages.admin.sender_help') }}</p>
                @if ($block !== null)
                    <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-rose-900">{{ __('qr_messages.admin.stopped_since') }}</p>
                    @if (Access::allows('admin.qr.stop'))<form method="POST" action="{{ route('admin.qr_messages.let_again', $block->id) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('qr_messages.admin.let_again') }}</button></form>@endif
                @endif
            </section>
            @foreach ($reports as $report)
                <section class="card space-y-3">
                    <div>
                        <h2 class="font-semibold">{{ __('qr_messages.reasons.'.$report->reason) }}</h2>
                        <p class="text-gray-600">{{ __('qr_messages.admin.by') }}: {{ $report->reporter?->name }} · {{ $time($report->created_at) }}</p>
                        @if ($report->note)<p class="mt-1 whitespace-pre-line break-words">{{ $report->note }}</p>@endif
                    </div>
                    @if (! $report->isOpen())
                        <p class="rounded-lg bg-gray-50 p-3"><span class="font-medium">{{ __('qr_messages.results.'.$report->result) }}</span> · {{ $report->closer?->name }}, {{ $time($report->closed_at) }}<span class="block break-words">{{ $report->answer }}</span></p>
                    @elseif (Access::allows('admin.qr.stop'))
                        <form method="POST" action="{{ route('admin.qr_messages.close', [$message->id, $report->id]) }}" class="space-y-3" novalidate>
                            @csrf
                            <x-form.select name="result" :label="__('qr_messages.fields.result')" :options="__('qr_messages.results')" :help="__('qr_messages.admin.stopped_help')" required />
                            <x-form.textarea name="answer" :label="__('qr_messages.fields.answer')" :help="__('qr_messages.admin.answer_help')" maxlength="500" required />
                            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('qr_messages.admin.close') }}</button>
                        </form>
                    @endif
                </section>
            @endforeach
        </aside>
    </div>
</x-layouts.admin>
