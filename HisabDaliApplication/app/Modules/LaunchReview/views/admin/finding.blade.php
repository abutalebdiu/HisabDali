{{-- M26.05 One finding and its steps. Needs $finding, $owners, $me. Added by hand (batch 18). --}}
@php
    use App\Modules\LaunchReview\Models\LaunchFinding; use App\Modules\LaunchReview\Support\LaunchChecks; use App\Support\Access\Access; use App\Support\Display;
    $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $server = $finding->source === 'server';
    $check = ['key' => $finding->check_key, 'values' => (array) $finding->found];
    $steps = match ($finding->state) {
        LaunchFinding::OPEN => $server ? [] : ['fixed'],
        LaunchFinding::CHECKING => in_array($me, [(string) $finding->fixed_by, (string) $finding->owner_id], true) ? ['reopen'] : ['confirm', 'reopen'],
        LaunchFinding::ACCEPTED => ['reopen'],
        default => $server ? [] : ['reopen'],
    };
    $steps = Access::allows('admin.launch_review.update') ? array_fill_keys($steps, 'admin.launch_review.findings.step') : [];
    if ($finding->isStillOpen() && ! $finding->isGrave() && Access::allows('admin.launch_review.sign')) { $steps['accept'] = 'admin.launch_review.findings.accept'; }
@endphp
<x-layouts.admin :title="$finding->number">
    @include('launch_review::admin._nav', ['active' => 'findings'])
    <h1 class="mb-1 flex flex-wrap items-center gap-2 text-xl font-semibold">{{ $finding->heading() }} @include('launch_review::admin._severity', ['severity' => $finding->severity])</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $finding->number }}, {{ __('launch_review.areas.'.$finding->area) }}, {{ __('launch_review.finding_state.'.$finding->state) }}, {{ __('launch_review.findings.'.$finding->source) }}, {{ $time($finding->created_at) }}</p>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card h-fit space-y-2 text-sm">
            @if ($server)
                <p class="break-words">{{ LaunchChecks::words($check, 'bad') }}</p>
                <p class="break-words text-gray-600">{{ __('launch_review.how') }} {{ LaunchChecks::words($check, 'fix') }}</p>
                <p class="help">{{ __('launch_review.findings.server_help') }}</p>
            @else
                <p class="whitespace-pre-line break-words">{{ $finding->detail }}</p>
            @endif
            <p>{{ __('launch_review.fields.owner_id') }}: <b>{{ $finding->owner?->name ?? __('launch_review.findings.nobody') }}</b></p>
            <p>{{ __('launch_review.fields.due_on') }}: <b>{{ Display::date($finding->due_on) }}</b> @if ($finding->isLate())<span class="text-red-800">{{ __('launch_review.findings.late') }}</span>@endif</p>
            @if ($finding->fix_note)<p class="break-words">{{ $finding->fixer?->name }} {{ $finding->fixed_at ? $time($finding->fixed_at) : '' }}: {{ $finding->fix_note }}</p>@endif
            @if ($finding->close_note)<p class="break-words">{{ $finding->closer?->name }} {{ $time($finding->closed_at) }}: {{ $finding->close_note }}</p>@endif
            @if ($finding->isGrave())<p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('launch_review.findings.grave_help') }}</p>@endif
        </section>
        <div class="space-y-4">
            @if ($steps !== [])
                <form method="POST" class="card space-y-3" novalidate>
                    @csrf
                    <x-form.textarea name="note" :label="__('launch_review.fields.note')" maxlength="1000" rows="3" required />
                    <div class="flex flex-wrap gap-2">
                        @foreach ($steps as $step => $name)
                            <button type="submit" formaction="{{ $step === 'accept' ? route($name, $finding) : route($name, [$finding, $step]) }}" @class(['btn-secondary' => ! in_array($step, ['fixed', 'confirm'], true), 'btn-primary !bg-indigo-600 hover:!bg-indigo-700' => in_array($step, ['fixed', 'confirm'], true)])>{{ __('launch_review.steps.'.$step) }}</button>
                        @endforeach
                    </div>
                </form>
            @endif
            @if ($finding->state !== LaunchFinding::FIXED && Access::allows('admin.launch_review.update'))
                <form method="POST" action="{{ route('admin.launch_review.findings.update', $finding) }}" class="card space-y-3" novalidate>
                    @csrf
                    @method('PUT')
                    <x-form.select name="owner_id" :label="__('launch_review.fields.owner_id')" :value="$finding->owner_id ?? $me" :options="$owners" required />
                    <x-form.date name="due_on" :label="__('launch_review.fields.due_on')" :value="$finding->due_on->toDateString()" required />
                    <x-form.select name="severity" :label="__('launch_review.fields.severity')" :value="$finding->severity" :options="(array) __('launch_review.severity')" required />
                    <button type="submit" class="btn-secondary">{{ __('launch_review.steps.change') }}</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.admin>
