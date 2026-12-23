{{-- M27.03 What farmers told: something is wrong in an entry. Needs $reports, $done. The admin sees the business, never a number. Added by hand (batch 25). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.admin :title="__('farm_knowledge.admin.nav_reports')">
    @include('farm_knowledge::admin.nav', ['active' => 'reports'])
    <h1 class="mb-3 text-xl font-semibold">{{ __('farm_knowledge.admin.nav_reports') }}</h1>
    <p class="mb-4 flex gap-3 text-sm">
        <a href="{{ route('admin.farm_knowledge.reports') }}" @class(['btn-link !px-0', 'font-semibold underline' => ! $done])>{{ __('farm_knowledge.admin.reports_new') }}</a>
        <a href="{{ route('admin.farm_knowledge.reports', ['show' => 'done']) }}" @class(['btn-link !px-0', 'font-semibold underline' => $done])>{{ __('farm_knowledge.admin.reports_done') }}</a>
    </p>
    @forelse ($reports as $report)
        <section class="card mb-3 !p-4">
            <p class="text-sm text-gray-600"><a href="{{ route('admin.farm_knowledge.show', $report->entry_id) }}" class="font-semibold text-indigo-700 hover:underline">{{ $report->entry->name() }}</a> · {{ __('farm_knowledge.admin.version', ['version' => Display::number($report->entry->version)]) }} · {{ $report->business?->name }} · {{ Display::date($report->created_at->timezone('Asia/Dhaka')) }}</p>
            <p class="mt-2 whitespace-pre-line">{{ $report->text }}</p>
            @if ($report->state === 'done')
                <p class="mt-2 text-sm text-gray-600">{{ $report->note }} ({{ __('farm_knowledge.admin.done_by', ['name' => $report->doer?->name, 'date' => Display::date($report->done_at?->timezone('Asia/Dhaka'))]) }})</p>
            @elseif (Access::allows('admin.farm_knowledge.update'))
                <form method="POST" action="{{ route('admin.farm_knowledge.reports.done', $report) }}" class="mt-3 flex flex-wrap items-end gap-2">
                    @csrf
                    @method('PATCH')
                    <div class="min-w-60 flex-1"><label class="label" for="note_{{ $report->getKey() }}">{{ __('farm_knowledge.report.note') }}</label><input type="text" id="note_{{ $report->getKey() }}" name="note" maxlength="500" class="input"></div>
                    <button type="submit" class="btn-secondary">{{ __('farm_knowledge.report.done') }}</button>
                </form>
            @endif
        </section>
    @empty
        <p class="card text-gray-600">{{ __('farm_knowledge.admin.reports_empty') }}</p>
    @endforelse
    <div class="mt-4">{{ $reports->links() }}</div>
</x-layouts.admin>
