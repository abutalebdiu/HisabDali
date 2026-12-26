{{-- M57.03, M58.04 One day: give it, another day, leave it out, take it back. Needs $task, $key, $today, $later (open days from it on), $mayUndo, $least. Added by hand (batch 35). --}}
@php use App\Support\Display; $open = $task->isOpen(); @endphp
<x-layouts.panel :title="$task->name">
    <a href="{{ route('panel.care_plans.of', $key) }}" class="btn-link !px-0">← {{ $task->who() }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $task->name }}</h1>
    <section class="card mb-4 mt-3 max-w-2xl space-y-1 text-sm">
        <p class="text-base font-medium">@include('care_plans::partials.day', ['day' => $task->due_on, 'today' => $today]) · {{ __('care_plans.kinds.'.$task->kind) }}</p>
        <p>{{ $task->who() }}</p>
        @if ($task->how)<p>{{ $task->how }}</p>@endif
        @if ($task->every)<p>{{ __('care_plans.every.'.$task->every_unit, ['n' => Display::number($task->every)]) }}</p>@endif
        @if ($task->note)<p class="text-gray-600">{{ $task->note }}</p>@endif
        @if ($task->plan)<p class="text-gray-600"><a href="{{ route('panel.care_plans.plans.show', $task->plan) }}" class="hover:underline">{{ __('care_plans.from_plan', ['name' => $task->plan->name]) }}</a></p>@endif
        @if (! $open)<p class="font-medium text-gray-700">{{ $task->state === 'done' && $task->record ? __('care_plans.given_on', ['day' => Display::date($task->record->done_on)]) : __('care_plans.states.'.$task->state) }}</p>@endif
        @if ($open && $task->rests)<p class="text-gray-600">{{ __('care_plans.over') }}</p>@endif
    </section>
    @error('tasks')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($open && ! $task->rests)
        @allowed('agri.livestock.record.create')<p class="mb-4"><a href="{{ route('panel.care_plans.give', ['tasks' => [$task->getKey()]]) }}" class="btn-primary">{{ __('care_plans.given') }}</a></p>@endallowed
        @allowed('agri.livestock.plan.manage')
            <div class="grid max-w-2xl gap-4 sm:grid-cols-2">
                <form method="POST" action="{{ route('panel.care_plans.tasks.move', $task) }}" class="card space-y-3" novalidate>@csrf<h2 class="font-semibold">{{ __('care_plans.other_day') }}</h2>
                    <x-form.date name="due_on" :label="__('care_plans.due_on')" :value="$task->due_on->toDateString()" :min="$today" required />
                    @if ($later > 1)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="rest" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300" @checked(old('rest'))> {{ __('care_plans.move_rest', ['n' => Display::number($later - 1)]) }}</label>@endif
                    <button type="submit" class="btn-secondary">{{ __('care_plans.move') }}</button></form>
                <form method="POST" action="{{ route('panel.care_plans.tasks.drop', $task) }}" class="card space-y-3">@csrf<h2 class="font-semibold">{{ __('care_plans.drop') }}</h2>
                    @if ($task->every)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="stop" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300"> {{ __('care_plans.drop_stop') }}</label>@endif
                    <button type="submit" class="btn-secondary">{{ __('care_plans.drop') }}</button></form>
            </div>
        @endallowed
    @elseif ($task->state === 'dropped')
        @allowed('agri.livestock.plan.manage')<form method="POST" action="{{ route('panel.care_plans.tasks.restore', $task) }}">@csrf<button type="submit" class="btn-secondary">{{ __('care_plans.restore') }}</button></form>@endallowed
    @endif
    @if ($task->record)<p class="mb-3"><a href="{{ route('panel.livestock.records.show', $task->record) }}" class="btn-link !px-0">{{ __('care_plans.record') }}</a></p>@endif
    @if ($mayUndo)
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('care_plans.undo') }}</summary>
            <form method="POST" action="{{ route('panel.care_plans.tasks.undo', $task) }}" class="mt-3 space-y-3" novalidate>@csrf
                <p class="text-sm text-gray-600">{{ __('care_plans.undo_note') }}@if ($task->record->detail('group') > 1) {{ __('livestock.together', ['n' => Display::number($task->record->detail('group'))]) }}@endif</p>
                <x-form.textarea name="reason" :label="__('livestock.fields.reason')" required minlength="{{ $least }}" maxlength="200" />
                <button type="submit" class="btn-danger">{{ __('care_plans.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
