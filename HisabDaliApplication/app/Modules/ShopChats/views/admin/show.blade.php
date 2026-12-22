{{-- M20.04 One talk for HisabDali, only to read. Needs $chat, $messages, $older, $why, $reports, $stopped. Added by hand (batch 17). --}}
@php use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; $button = '!bg-indigo-600 hover:!bg-indigo-700'; @endphp
<x-layouts.admin :title="__('shop_chat.admin.title')">
    <a href="{{ route('admin.shop_chats.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('shop_chat.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $chat->buyer?->name }} · {{ $chat->business?->name }}</h1>
    <p class="mb-4 break-words text-sm text-gray-600">{{ __('shop_chat.kinds.'.$chat->kind) }}@if ($chat->kind !== 'shop'): {{ $chat->subject }}@endif · {{ __('shop_chat.admin.why.'.$why) }} · {{ __('shop_chat.admin.written') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            @include('shop_chats::partials.thread', ['viewer' => 'support', 'latest' => true, 'photoRoute' => 'admin.shop_chats.photo', 'showRoute' => 'admin.shop_chats.show', 'freshRoute' => null])
        </section>
        <aside class="space-y-4">
            @foreach ($reports as $report)
                <section class="card space-y-3 text-sm">
                    <div>
                        <h2 class="font-semibold">{{ __('shop_chat.reasons.'.$report->reason) }}</h2>
                        <p class="text-gray-600">{{ __('shop_chat.sides.'.$report->side) }}: {{ $report->reporter?->name }} · {{ $time($report->created_at) }}</p>
                        @if ($report->note)<p class="mt-1 whitespace-pre-line break-words">{{ $report->note }}</p>@endif
                    </div>
                    @if (! $report->isOpen())
                        <p class="rounded-lg bg-gray-50 p-3"><span class="font-medium">{{ __('shop_chat.results.'.$report->result) }}</span> · {{ $report->closer?->name }}, {{ $time($report->closed_at) }}<span class="block break-words">{{ $report->answer }}</span></p>
                    @else
                        @allowed('admin.shop_chat.decide')
                        <form method="POST" action="{{ route('admin.shop_chats.close', [$chat, $report]) }}" class="space-y-3" novalidate>
                            @csrf
                            <x-form.select name="result" :id="'result_'.$report->id" :label="__('shop_chat.result')" :options="__('shop_chat.results')" required />
                            <x-form.textarea name="answer" :id="'answer_'.$report->id" :label="__('shop_chat.answer')" :help="__('shop_chat.answer_help')" maxlength="500" required />
                            <button type="submit" class="btn-primary {{ $button }}">{{ __('shop_chat.admin.close') }}</button>
                        </form>
                        @endallowed
                    @endif
                </section>
            @endforeach
            @if ($stopped)
                <section class="card space-y-3 text-sm">
                    <p>{{ __('shop_chat.admin.is_stopped') }}</p>
                    @allowed('admin.shop_chat.decide')
                    <form method="POST" action="{{ route('admin.shop_chats.let_again', $chat) }}">@csrf<button type="submit" class="btn-secondary">{{ __('shop_chat.admin.let_again') }}</button></form>
                    @endallowed
                </section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
