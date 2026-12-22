{{-- M20.04 Block the other one, tell HisabDali. Needs $chat, $why, $report (what this side told last, or null), $routes (block and report, route names) and $side. Added by hand (batch 17). --}}
<div class="space-y-3 text-sm">
    @if ($why === null || $why === 'you_blocked')
        <form method="POST" action="{{ route($routes['block'], $chat) }}">
            @csrf
            <input type="hidden" name="on" value="{{ $why === null ? 1 : 0 }}">
            <button type="submit" class="btn-secondary">{{ __('shop_chat.'.($why === null ? 'block_' : 'unblock_').$side) }}</button>
            @if ($why === null)<p class="help">{{ __('shop_chat.block_help') }}</p>@endif
        </form>
    @endif
    @if ($report?->isOpen())
        <p class="rounded-xl bg-amber-50 px-4 py-3 text-amber-900">{{ __('shop_chat.report_waits') }}</p>
    @else
        @if ($report !== null)<p class="rounded-xl bg-gray-50 px-4 py-3 text-gray-700">{{ __('shop_chat.decided', ['result' => __('shop_chat.results.'.$report->result)]) }}<span class="mt-1 block break-words">{{ $report->answer }}</span></p>@endif
        <details @if ($errors->has('reason') || $errors->has('note')) open @endif>
            <summary class="cursor-pointer font-medium text-gray-700">{{ __('shop_chat.report') }}</summary>
            <form method="POST" action="{{ route($routes['report'], $chat) }}" class="mt-3 max-w-md space-y-3" novalidate>
                @csrf
                <p class="text-gray-600">{{ __('shop_chat.report_help') }}</p>
                <x-form.select name="reason" :label="__('shop_chat.reason')" :options="__('shop_chat.reasons')" required />
                <x-form.textarea name="note" :label="__('shop_chat.report_note')" maxlength="500" />
                <button type="submit" class="btn-primary">{{ __('shop_chat.report_send') }}</button>
            </form>
        </details>
    @endif
</div>
