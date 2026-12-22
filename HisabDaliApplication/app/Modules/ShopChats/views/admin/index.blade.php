{{-- M20.04 Reported talks (/admin/shop_chats). Needs $reports, $tab, $counts. Added by hand (batch 17). --}}
@php use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('shop_chat.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('shop_chat.admin.title') }}</h1>
        <a href="{{ route('admin.shop_chats.settings') }}" class="btn-secondary">{{ __('shop_chat.settings.title') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_chat.admin.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.shop_chats.index', 'statuses' => __('shop_chat.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])
    @if ($reports->isEmpty())
        <p class="card text-gray-600">{{ __('shop_chat.admin.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('shop_chat.reason') }}</th><th>{{ __('shop_chat.admin.by') }}</th><th>{{ __('shop_chat.admin.shop') }}</th><th>{{ __('shop_chat.admin.buyer') }}</th><th>{{ __('shop_chat.admin.when') }}</th><th>{{ __('shop_chat.result') }}</th></tr></thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td><a href="{{ route('admin.shop_chats.show', $report->chat) }}" class="text-indigo-700 hover:underline">{{ __('shop_chat.reasons.'.$report->reason) }}</a></td>
                            <td>{{ __('shop_chat.sides.'.$report->side) }}</td>
                            <td>{{ $report->chat->business?->name }}</td>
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
