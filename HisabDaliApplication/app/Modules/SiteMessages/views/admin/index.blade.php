{{-- What people sent from the website (/admin/site_messages). Needs $messages, $tab, $counts, $search, $kind. Added by hand (batch 20). --}}
@php use App\Modules\SiteMessages\Models\SiteMessage; use App\Modules\SiteMessages\Support\SiteMessages; use App\Support\Display; $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<x-layouts.admin :title="__('site_messages.title')">
    <h1 class="text-xl font-semibold">{{ __('site_messages.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('site_messages.intro', ['hours' => Display::number((int) SiteMessages::setting('answer_hours')), 'months' => Display::number((int) SiteMessages::setting('keep_months'))]) }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.site_messages.index', 'statuses' => __('site_messages.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search, 'kind' => $kind]])

    <form method="GET" action="{{ route('admin.site_messages.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('site_messages.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="kind" class="input max-w-xs" aria-label="{{ __('site_messages.kind') }}">
            <option value="">{{ __('site_messages.all_kinds') }}</option>
            @foreach (SiteMessage::KINDS as $key)<option value="{{ $key }}" @selected($kind === $key)>{{ __('site_messages.kinds.'.$key) }}</option>@endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '' || $kind !== null)<a href="{{ route('admin.site_messages.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($messages->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $kind === null ? __('site_messages.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('site_messages.number') }}</th><th>{{ __('site_messages.kind') }}</th><th>{{ __('site_messages.subject') }}</th><th>{{ __('site_messages.person') }}</th><th>{{ __('site_messages.state') }}</th><th>{{ __('site_messages.came') }}</th><th>{{ __('site_messages.taker') }}</th></tr></thead>
                <tbody>
                    @foreach ($messages as $message)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.site_messages.show', $message->number) }}" class="text-indigo-700 hover:underline">{{ $message->number }}</a></td>
                            <td>{{ __('site_messages.kinds.'.$message->kind) }}</td>
                            <td class="max-w-xs truncate">{{ $message->subject }}</td>
                            <td class="whitespace-nowrap">{{ $message->name }}<span class="block text-xs text-gray-500">{{ $message->maskedMobile() }}</span></td>
                            <td>{{ $message->stateLabel() }}@if ($message->isLate())<span class="block text-xs font-medium text-red-700">{{ __('site_messages.late') }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $time($message->created_at) }}</td>
                            <td>{{ $message->taker?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $messages->links() }}</div>
    @endif
</x-layouts.admin>
