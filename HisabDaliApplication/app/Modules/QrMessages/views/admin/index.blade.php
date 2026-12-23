{{-- M35.04 Reported QR messages and stopped senders (/admin/qr_messages). Needs $tab, $counts, $reports or $blocks. Added by hand (batch 23). --}}
@php use App\Support\Access\Access; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('qr_messages.admin.title')">
    <a href="{{ route('admin.qr_codes.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('qr_messages.admin.back') }}</a>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('qr_messages.admin.title') }}</h1>
        <a href="{{ route('admin.qr_messages.settings') }}" class="btn-secondary">{{ __('qr_messages.settings.title') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_messages.admin.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.qr_messages.index', 'statuses' => __('qr_messages.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])
    @if (($reports ?? $blocks)->isEmpty())
        <p class="card text-gray-600">{{ __('qr_messages.admin.empty') }}</p>
    @elseif ($reports !== null)
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('qr_messages.admin.number') }}</th><th>{{ __('qr_messages.fields.reason') }}</th><th>{{ __('qr_messages.admin.business') }}</th><th>{{ __('qr_messages.admin.when') }}</th><th>{{ __('qr_messages.fields.result') }}</th></tr></thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.qr_messages.show', $report->qr_message_id) }}" class="text-indigo-700 hover:underline">{{ $report->message?->number }}</a><span class="block text-xs text-gray-500">{{ $report->message?->topicLabel() }}</span></td>
                            <td>{{ __('qr_messages.reasons.'.$report->reason) }}</td>
                            <td>{{ $report->business?->name }}</td>
                            <td class="whitespace-nowrap">{{ $time($report->created_at) }}</td>
                            <td>{{ $report->result ? __('qr_messages.results.'.$report->result) : '—' }}@if ($report->closer)<span class="block text-xs text-gray-500">{{ $report->closer->name }}, {{ $time($report->closed_at) }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $reports->links() }}</div>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('qr_messages.admin.number') }}</th><th>{{ __('qr_messages.admin.sender') }}</th><th>{{ __('qr_messages.admin.when') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($blocks as $block)
                        <tr>
                            <td class="whitespace-nowrap">@if ($block->message)<a href="{{ route('admin.qr_messages.show', $block->qr_message_id) }}" class="text-indigo-700 hover:underline">{{ $block->message->number }}</a>@else — @endif</td>
                            <td>{{ $block->person?->name ?? __('qr_messages.admin.sender_none') }}</td>
                            <td class="whitespace-nowrap">{{ $time($block->created_at) }}@if ($block->maker)<span class="block text-xs text-gray-500">{{ $block->maker->name }}</span>@endif</td>
                            <td>@if (Access::allows('admin.qr.stop'))<form method="POST" action="{{ route('admin.qr_messages.let_again', $block->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('qr_messages.admin.let_again') }}</button></form>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $blocks->links() }}</div>
    @endif
</x-layouts.admin>
