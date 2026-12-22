{{-- M20.02 Disputes at HisabDali (/admin/disputes). Needs $disputes, $tab, $counts, $search. Added by hand (batch 16). --}}
@php use App\Modules\Disputes\Support\DisputeSettings; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('dispute.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('dispute.admin.title') }}</h1>
        <a href="{{ route('admin.disputes.settings') }}" class="btn-secondary">{{ __('dispute.settings.title') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('dispute.admin.intro', ['hours' => Display::number((int) DisputeSettings::get('decide_hours'))]) }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.disputes.index', 'statuses' => __('dispute.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])

    <form method="GET" action="{{ route('admin.disputes.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('dispute.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.disputes.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($disputes->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('dispute.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('dispute.number') }}</th><th>{{ __('dispute.seller') }}</th><th>{{ __('dispute.fields.wants') }}</th><th>{{ __('dispute.fields.decision') }}</th><th>{{ __('dispute.state') }}</th><th>{{ __('dispute.until') }}</th></tr></thead>
                <tbody>
                    @foreach ($disputes as $dispute)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.disputes.show', $dispute->number) }}" class="text-indigo-700 hover:underline">{{ $dispute->number }}</a><span class="block text-xs text-gray-500">{{ $dispute->order?->number }}</span></td>
                            <td>{{ $dispute->business?->name }}</td>
                            <td>{{ $dispute->wantsLabel() }}</td>
                            <td>{{ $dispute->decisionLabel() ?: '—' }}</td>
                            <td>@include('disputes::partials.state')</td>
                            <td class="whitespace-nowrap">{{ $time($dispute->isOver() ? $dispute->closed_at : match ($dispute->state) { 'seller' => $dispute->answer_by, 'decided' => $dispute->appeal_by, 'paying' => $dispute->pay_by, 'paid' => $dispute->confirm_by, 'check' => $dispute->not_come_at, default => $dispute->decide_by }) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $disputes->links() }}</div>
    @endif
</x-layouts.admin>
