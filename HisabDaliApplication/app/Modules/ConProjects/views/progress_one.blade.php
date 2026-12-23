{{-- M45.01 The progress of one project: the form and every entry (/panel/con_progress/{project}). Needs $project, $entries, $mayWrite, $today, $formKey, $bag. Added by hand (batch 28). --}}
@php use App\Support\Access\Access; use App\Support\Display; $e = $errors->getBag($bag); $f = fn (string $k) => __('con_projects.progress.fields.'.$k); $now = $entries->currentPage() === 1 ? $entries->first() : null; $all = Access::allows('service.contractor.project.manage'); @endphp
<x-layouts.panel :title="__('con_projects.progress.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_progress.index') }}" class="btn-link !px-0">← {{ __('con_projects.progress.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $project->name }}</h1><p class="mb-4 text-sm text-gray-600">{{ $project->party->name }} · <a href="{{ route('panel.con_projects.show', $project) }}" class="underline">{{ __('con_projects.show.details') }}</a></p>
    @if ($mayWrite)
        <form method="POST" action="{{ route('panel.con_progress.store', $project) }}" class="card mb-4 max-w-xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">
            <div class="grid grid-cols-2 gap-3">
                <div><label for="percent" class="label">{{ $f('percent') }}</label><input id="percent" name="percent" inputmode="numeric" autocomplete="off" value="{{ old('percent', $now ? Display::number($now->percent) : '') }}" @class(['input !py-3 text-lg', 'input-error' => $e->has('percent')])>@if ($e->has('percent'))<p class="error">{{ $e->first('percent') }}</p>@endif</div>
                <div><label for="on_day" class="label">{{ $f('on_day') }}</label><input id="on_day" type="date" name="on_day" value="{{ old('on_day', $today) }}" max="{{ $today }}" @class(['input !py-3', 'input-error' => $e->has('on_day')])>@if ($e->has('on_day'))<p class="error">{{ $e->first('on_day') }}</p>@endif</div>
            </div>
            <div><label for="note" class="label">{{ $f('note') }}</label><input id="note" name="note" maxlength="250" value="{{ old('note') }}" class="input">@if ($e->has('note'))<p class="error">{{ $e->first('note') }}</p>@endif</div>
            @if ($now)<div><label for="reason" class="label">{{ $f('reason') }}</label><input id="reason" name="reason" maxlength="250" value="{{ old('reason') }}" @class(['input', 'input-error' => $e->has('reason')])><p class="help">{{ __('con_projects.progress.reason_help') }}</p>@if ($e->has('reason'))<p class="error">{{ $e->first('reason') }}</p>@endif</div>@endif
            <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('con_projects.progress.save') }}</button>
            <p class="help">{{ __('con_projects.progress.help') }}</p>
        </form>
    @endif
    <h2 class="mb-2 font-semibold">{{ __('con_projects.progress.entries') }}</h2>
    @if ($entries->isEmpty())<p class="card text-gray-600">{{ __('con_projects.progress.no_entries') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">@foreach ($entries as $entry)
            <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm"><div class="min-w-0"><p class="font-medium">{{ Display::date($entry->on_day) }}</p>@if ($entry->note)<p class="text-gray-700">{{ $entry->note }}</p>@endif @if ($entry->reason)<p class="text-gray-700">{{ $f('reason') }}: {{ $entry->reason }}</p>@endif<p class="text-xs text-gray-600">{{ $entry->writer?->name }}</p></div>
                <div class="shrink-0 text-right"><p class="text-lg font-semibold tabular-nums">{{ Display::number($entry->percent) }}%</p>
                    @if ($mayWrite && ($all || ($entry->created_by === auth()->id() && $entry->created_at->timezone('Asia/Dhaka')->toDateString() === $today)))<details><summary class="cursor-pointer text-xs text-red-700">{{ __('con_projects.progress.remove') }}</summary><form method="POST" action="{{ route('panel.con_progress.destroy', [$project, $entry]) }}" class="mt-2">@csrf @method('DELETE')<p class="mb-1 text-xs">{{ __('con_projects.progress.remove_sure') }}</p><button type="submit" class="btn-danger !px-3 !py-1.5 text-sm">{{ __('con_projects.progress.remove') }}</button></form></details>@endif</div></li>
        @endforeach</ul><div class="mt-3">{{ $entries->links() }}</div>
    @endif
</x-layouts.panel>
