{{-- M80.06 One reported talk about an ad for HisabDali, only to read. Needs $chat, $messages, $older, $reports, $stopped. Added by hand (batch 20). --}}
@php use App\Support\Access\Access; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('ad_chat.admin.title')">
    <a href="{{ route('admin.ad_chats.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ad_chat.admin.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $chat->poster?->name }} · {{ $chat->buyer?->name }}</h1>
    <p class="mb-4 break-words text-sm text-gray-600">{{ $chat->subject }}@if ($chat->ad && ! $chat->ad->isDraft() && Access::allows('admin.ad.view')) · <a href="{{ route('admin.ads.show', $chat->ad->getKey()) }}" class="text-indigo-700 hover:underline">{{ __('ad_chat.admin.see_ad') }} ({{ $chat->ad->number }})</a>@endif · {{ __('shop_chat.admin.written') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            @include('ad_chats::partials.thread', ['viewer' => 'support', 'latest' => true, 'photoRoute' => 'admin.ad_chats.photo', 'showRoute' => 'admin.ad_chats.show', 'freshRoute' => null])
        </section>
        <aside class="space-y-4">
            @foreach ($reports as $report)
                <section class="card space-y-3 text-sm">
                    <div>
                        <h2 class="font-semibold">{{ __('ad_chat.reasons.'.$report->reason) }}</h2>
                        <p class="text-gray-600">{{ __('ad_chat.sides.'.$report->side) }}: {{ $report->reporter?->name }} · {{ $time($report->created_at) }}</p>
                        @if ($report->note)<p class="mt-1 whitespace-pre-line break-words">{{ $report->note }}</p>@endif
                    </div>
                    @if (! $report->isOpen())
                        <p class="rounded-lg bg-gray-50 p-3"><span class="font-medium">{{ __('shop_chat.results.'.$report->result) }}</span> · {{ $report->closer?->name }}, {{ $time($report->closed_at) }}<span class="block break-words">{{ $report->answer }}</span></p>
                    @else
                        @allowed('admin.shop_chat.decide')
                        <form method="POST" action="{{ route('admin.ad_chats.close', [$chat, $report]) }}" class="space-y-3" novalidate>
                            @csrf
                            <x-form.select name="result" :id="'result_'.$report->id" :label="__('shop_chat.result')" :options="__('shop_chat.results')" required />
                            <x-form.textarea name="answer" :id="'answer_'.$report->id" :label="__('shop_chat.answer')" :help="__('shop_chat.answer_help')" maxlength="500" required />
                            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('shop_chat.admin.close') }}</button>
                        </form>
                        @endallowed
                    @endif
                </section>
            @endforeach
            @if ($stopped)
                <section class="card space-y-3 text-sm">
                    <p>{{ __('shop_chat.admin.is_stopped') }}</p>
                    @allowed('admin.shop_chat.decide')
                    <form method="POST" action="{{ route('admin.ad_chats.let_again', $chat) }}">@csrf<button type="submit" class="btn-secondary">{{ __('shop_chat.admin.let_again') }}</button></form>
                    @endallowed
                </section>
            @endif
            @allowed('admin.ad.sanction')
            @if (Route::has('admin.ad_people.index'))<p class="text-xs text-gray-600"><a href="{{ route('admin.ad_people.index') }}" class="text-indigo-700 hover:underline">{{ __('ad_chat.admin.ban_hint') }}</a></p>@endif
            @endallowed
        </aside>
    </div>
</x-layouts.admin>
