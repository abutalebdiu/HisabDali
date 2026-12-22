{{-- M80.06 Reported talks about personal ads (/admin/ad_chats). Needs $reports, $tab, $counts. Added by hand (batch 20). --}}
@php use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('ad_chat.admin.title')">
    <h1 class="text-xl font-semibold">{{ __('ad_chat.admin.title') }}</h1>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('ad_chat.admin.intro') }}</p>
    <p class="mt-1 mb-4 max-w-3xl text-xs text-gray-500">{{ __('ad_chat.admin.limits') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.ad_chats.index', 'statuses' => __('shop_chat.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])
    @if ($reports->isEmpty())
        <p class="card text-gray-600">{{ __('shop_chat.admin.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('ad_chat.report.reason') }}</th><th>{{ __('ad_chat.admin.by') }}</th><th>{{ __('ad_chat.admin.ad') }}</th><th>{{ __('ad_chat.sides.poster') }}</th><th>{{ __('ad_chat.sides.buyer') }}</th><th>{{ __('ad_chat.admin.when') }}</th><th>{{ __('shop_chat.result') }}</th></tr></thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td><a href="{{ route('admin.ad_chats.show', $report->chat) }}" class="text-indigo-700 hover:underline">{{ __('ad_chat.reasons.'.$report->reason) }}</a></td>
                            <td>{{ __('ad_chat.sides.'.$report->side) }}</td>
                            <td class="whitespace-nowrap font-mono text-xs">{{ $report->chat->ad?->number ?? '—' }}</td>
                            <td>{{ $report->chat->poster?->name }}</td>
                            <td>{{ $report->chat->buyer?->name }}</td>
                            <td class="whitespace-nowrap">{{ $time($report->created_at) }}</td>
                            <td>{{ $report->result ? __('shop_chat.results.'.$report->result) : '—' }}@if ($report->closer)<span class="block text-xs text-gray-500">{{ $report->closer->name }}, {{ $time($report->closed_at) }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $reports->links() }}</div>
    @endif
</x-layouts.admin>
