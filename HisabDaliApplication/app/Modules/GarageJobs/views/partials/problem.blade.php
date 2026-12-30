{{-- M84.02 One problem: what was found, not done and why. Needs $problem, $may (bool: may write). Added by hand (batch 47). --}}
<div class="py-3"><div class="flex items-start justify-between gap-3"><p class="font-medium">{{ $problem->words }}</p><span @class(['shrink-0 text-sm', 'text-emerald-800' => $problem->state === 'done', 'text-amber-900' => $problem->state === 'not_done', 'text-gray-600' => $problem->state === 'open'])>{{ __('garage_jobs.problem_states.'.$problem->state) }}</span></div>
    @if ($problem->found)<p class="whitespace-pre-line text-sm text-gray-700">{{ __('garage_jobs.show.found', ['words' => $problem->found]) }}</p>@endif
    @if ($problem->reason)<p class="text-sm text-amber-900">{{ __('garage_jobs.show.not_done', ['reason' => $problem->reason]) }}</p>@endif
    @if ($may)<details class="mt-1"><summary class="cursor-pointer text-sm text-emerald-800">{{ __('garage_jobs.fields.found') }}</summary>
        <form method="POST" action="{{ route('panel.garage_work.problem', $problem) }}" class="mt-2 space-y-2" novalidate>@csrf
            <textarea name="found" maxlength="500" rows="2" class="input" aria-label="{{ __('garage_jobs.fields.found') }}">{{ $problem->found }}</textarea>
            <button type="submit" class="btn-secondary">{{ __('garage_jobs.work.found_save') }}</button></form>
        @if ($problem->state !== 'open')<form method="POST" action="{{ route('panel.garage_work.problem', $problem) }}" class="mt-2">@csrf<button type="submit" name="state" value="open" class="btn-link !px-0">{{ __('garage_jobs.work.line_undo') }}</button></form>
        @else<div class="mt-2 flex flex-wrap items-end gap-2"><form method="POST" action="{{ route('panel.garage_work.problem', $problem) }}">@csrf<button type="submit" name="state" value="done" class="btn-secondary">{{ __('garage_jobs.problem_states.done') }}</button></form>
            <form method="POST" action="{{ route('panel.garage_work.problem', $problem) }}" class="flex min-w-0 flex-1 gap-2">@csrf<input type="text" name="reason" maxlength="200" class="input" placeholder="{{ __('garage_jobs.fields.reason') }}" aria-label="{{ __('garage_jobs.fields.reason') }}"><button type="submit" name="state" value="not_done" class="btn-secondary shrink-0">{{ __('garage_jobs.work.not_done_save') }}</button></form></div>@endif
    </details>@endif</div>
