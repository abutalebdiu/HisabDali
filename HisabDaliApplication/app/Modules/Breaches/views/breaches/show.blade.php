{{--
    M26.08 One incident (PG-D21 → incident). Written by hand from the generated show page: the
    reference with status and severity; the deadline clock (hours left, red when late) and the
    internal targets; triage with the suggested severity (BR-M26.08-02) and a required note; the
    holds; the subject counts with a link to the list; the emergency actions (each with step-up,
    BR-M26.08-04) and "নিয়ন্ত্রণে এসেছে"; the decision with the lawyer; the notice in Bangla and
    English with the SMS segment count, approval (Super, step-up), pause and resume; the authority
    report (printable page, stored) and its submission; close and reopen; a note; the history.
    Forms show only to those who may use them; nothing here shows a subject's name or number.
--}}
@php
    use App\Support\Display;
    $at = fn ($t) => $t ? Display::date($t->copy()->timezone('Asia/Dhaka')).' '.Display::digits($t->copy()->timezone('Asia/Dhaka')->format('H:i')) : '—';
    $local = fn ($t) => $t ? $t->copy()->timezone('Asia/Dhaka')->format('Y-m-d\TH:i') : null;
    $closed = $incident->isClosed();
    $hours = $incident->hoursLeft();
@endphp

<x-layouts.admin :title="$incident->ref">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
        <div>
            <a href="{{ route('admin.breach_incidents.index') }}" class="btn-link text-sm">← {{ __('breaches.title') }}</a>
            <h1 class="text-xl sm:text-2xl font-semibold font-mono">{{ $incident->ref }}</h1>
        </div>
        <div class="flex gap-1">@include('breaches::breaches._status', ['incident' => $incident])</div>
    </div>
    <p class="text-gray-800 mb-4 max-w-3xl">{{ $incident->summary }}</p>

    {{-- Deadline clock and internal targets (workflow step 9) --}}
    <div class="grid gap-3 sm:grid-cols-2 mb-4">
        <div @class(['card !p-4', '!border-red-300 !bg-red-50' => $hours !== null && $hours < 0])>
            <h2 class="text-sm font-semibold text-gray-700">{{ __('breaches.deadline.title') }}</h2>
            @if ($incident->report_due_at === null)
                <p class="mt-1 text-sm text-gray-600">{{ __('breaches.deadline.none') }}</p>
            @elseif ($hours === null)
                <p class="mt-1 text-sm text-gray-600">{{ __('breaches.deadline.stopped', ['date' => $at($incident->report_due_at)]) }}</p>
            @else
                <p @class(['mt-1 text-lg font-semibold', 'text-red-700' => $hours < 0, 'text-gray-900' => $hours >= 0])>
                    {{ $hours < 0 ? __('breaches.deadline.late', ['h' => Display::number((string) abs((int) $hours))]) : __('breaches.deadline.left', ['h' => Display::number((string) (int) $hours)]) }}
                </p>
                <p class="text-xs text-gray-500">{{ __('breaches.deadline.due', ['date' => $at($incident->report_due_at)]) }}</p>
            @endif
        </div>
        <div class="card !p-4">
            <h2 class="text-sm font-semibold text-gray-700">{{ __('breaches.targets.title') }}</h2>
            <ul class="mt-1 space-y-1 text-sm">
                @foreach ($incident->targets() as $key => $target)
                    @php $late = $target['met'] ? $target['met']->gt($target['due']) : now()->gt($target['due']); @endphp
                    <li class="flex justify-between gap-2">
                        <span>{{ __('breaches.targets.'.$key) }}</span>
                        <span @class(['text-xs', 'text-red-700' => $late, 'text-emerald-700' => ! $late && $target['met'], 'text-gray-500' => ! $late && ! $target['met']])>
                            {{ $target['met'] ? __('breaches.targets.met', ['date' => $at($target['met'])]) : __('breaches.targets.by', ['date' => $at($target['due'])]) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            {{-- Facts and triage --}}
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.triage') }}</h2>
                <dl class="mt-3 grid grid-cols-[10rem_1fr] gap-x-3 gap-y-2 text-sm">
                    <dt class="text-gray-500">{{ __('breaches.fields.detected_at') }}</dt><dd>{{ $at($incident->detected_at) }} · {{ __('breaches.options.detection_source.'.$incident->detection_source) }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.started_at') }}</dt><dd>{{ $at($incident->started_at) }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.exposure') }}</dt><dd>{{ __('breaches.options.exposure.'.$incident->exposure) }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.data_categories') }}</dt><dd>{{ collect($incident->data_categories)->map(fn ($c) => __('breaches.options.data_categories.'.$c))->implode(', ') ?: '—' }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.systems') }}</dt><dd>{{ collect($incident->systems)->map(fn ($c) => __('breaches.options.systems.'.$c))->implode(', ') ?: '—' }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.estimated_subjects') }}</dt><dd>{{ $incident->estimated_subjects !== null ? Display::number((string) $incident->estimated_subjects) : '—' }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.affected_scope') }}</dt><dd class="whitespace-pre-line">{{ $incident->affected_scope ?: '—' }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.opened_by') }}</dt><dd>{{ $incident->opener?->name ?? '—' }} · {{ $at($incident->created_at) }}</dd>
                </dl>
                @if ($suggested)
                    <p class="mt-3 text-sm text-indigo-800">{{ __('breaches.suggested', ['severity' => __('breaches.options.severity.'.$suggested)]) }}</p>
                @endif

                @if ($can['update'] && ! $closed)
                    <details class="mt-4" @if (! $incident->triaged() || $errors->hasAny(['severity', 'exposure', 'data_categories', 'systems', 'affected_scope', 'summary'])) open @endif>
                        <summary class="btn-secondary cursor-pointer inline-flex">{{ __('breaches.triage_button') }}</summary>
                        <form method="POST" action="{{ route('admin.breach_incidents.update', $incident) }}" class="mt-3 space-y-4">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $incident->version }}">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-form.textarea name="summary" id="triage_summary" :label="__('breaches.fields.summary')" :value="$incident->summary" required maxlength="500" />
                                <x-form.text type="datetime-local" name="started_at" id="triage_started_at" :label="__('breaches.fields.started_at')" :value="$local($incident->started_at)" />
                                <x-form.select name="severity" :label="__('breaches.fields.severity')" :value="$incident->severity ?? $suggested" :options="['' => '—'] + __('breaches.options.severity')" />
                                <x-form.select name="exposure" :label="__('breaches.fields.exposure')" :value="$incident->exposure" :options="__('breaches.options.exposure')" />
                                <x-form.checkboxes name="data_categories" :label="__('breaches.fields.data_categories')" :value="$incident->data_categories" :options="__('breaches.options.data_categories')" />
                                <x-form.checkboxes name="systems" :label="__('breaches.fields.systems')" :value="$incident->systems" :options="__('breaches.options.systems')" />
                                <x-form.number name="estimated_subjects" :label="__('breaches.fields.estimated_subjects')" :value="$incident->estimated_subjects" :decimals="0" />
                                <x-form.textarea name="affected_scope" :label="__('breaches.fields.affected_scope')" :value="$incident->affected_scope" maxlength="2000" />
                                <x-form.textarea name="note" id="triage_note" :label="__('breaches.fields.note')" required minlength="10" maxlength="2000" />
                            </div>
                            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                        </form>
                    </details>
                @endif
            </section>

            {{-- Emergency actions (BR-M26.08-04) --}}
            @if ($can['update'] && ! $closed)
                <section class="card">
                    <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.actions') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('breaches.actions_help') }}</p>
                    @if ($can['actions'] !== [])
                        <form method="POST" action="{{ route('admin.breach_incidents.actions', $incident) }}" class="mt-3 grid gap-4 sm:grid-cols-2"
                              onsubmit="return confirm(@js(__('breaches.action_confirm')))">
                            @csrf
                            <x-form.select name="action" :label="__('breaches.fields.action')" required :options="collect(__('breaches.actions'))->only(array_keys($can['actions']))->all()" />
                            <x-form.select name="scope" :label="__('breaches.fields.scope')" :options="__('breaches.options.scope')" :help="__('breaches.help.scope')" />
                            <x-form.text name="business_id" :label="__('breaches.fields.business_id')" :help="__('breaches.help.business_id')" />
                            <x-form.text name="module" :label="__('breaches.fields.module')" :help="__('breaches.help.module')" />
                            <x-form.select name="what" :label="__('breaches.fields.what')" :options="['' => '—'] + __('breaches.options.what')" :help="__('breaches.help.what')" />
                            <x-form.text name="step_up_code" id="action_step_up" :label="__('breaches.fields.step_up_code')" inputmode="numeric" autocomplete="one-time-code" required />
                            <x-form.textarea name="note" id="action_note" :label="__('breaches.fields.note')" required minlength="10" maxlength="2000" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary !bg-red-600 hover:!bg-red-700">{{ __('breaches.action_button') }}</button></div>
                        </form>
                    @endif
                    @if ($incident->status === 'open')
                        <form method="POST" action="{{ route('admin.breach_incidents.contain', $incident) }}" class="mt-4 flex flex-col gap-2 border-t border-gray-100 pt-4">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $incident->version }}">
                            <x-form.textarea name="note" id="contain_note" :label="__('breaches.contain_note')" required minlength="10" maxlength="2000" />
                            <div><button type="submit" class="btn-secondary">{{ __('breaches.contain_button') }}</button></div>
                        </form>
                    @endif
                </section>
            @endif

            {{-- Decision with the lawyer (workflow step 6) --}}
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.decision') }}</h2>
                <dl class="mt-3 grid grid-cols-[10rem_1fr] gap-x-3 gap-y-2 text-sm">
                    <dt class="text-gray-500">{{ __('breaches.fields.report_needed') }}</dt><dd>{{ __('breaches.options.yes_no.'.$incident->report_needed) }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.notify_needed') }}</dt><dd>{{ __('breaches.options.yes_no.'.$incident->notify_needed) }}</dd>
                    <dt class="text-gray-500">{{ __('breaches.fields.lawyer_reviewed_at') }}</dt><dd>{{ $incident->lawyerReviewed() ? $at($incident->lawyer_reviewed_at).' · '.$incident->lawyer_reference : __('breaches.lawyer_missing') }}</dd>
                    @if ($incident->decision_reason)<dt class="text-gray-500">{{ __('breaches.fields.decision_reason') }}</dt><dd class="whitespace-pre-line">{{ $incident->decision_reason }}</dd>@endif
                </dl>
                @if ($can['update'] && ! $closed)
                    <details class="mt-4" @if ($errors->hasAny(['report_needed', 'notify_needed', 'decision_reason', 'lawyer_reviewed_at', 'lawyer_reference'])) open @endif>
                        <summary class="btn-secondary cursor-pointer inline-flex">{{ __('breaches.decision_button') }}</summary>
                        <form method="POST" action="{{ route('admin.breach_incidents.decision', $incident) }}" class="mt-3 grid gap-4 sm:grid-cols-2">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $incident->version }}">
                            <x-form.select name="report_needed" :label="__('breaches.fields.report_needed')" :value="$incident->report_needed" required :options="__('breaches.options.yes_no')" />
                            <x-form.select name="notify_needed" :label="__('breaches.fields.notify_needed')" :value="$incident->notify_needed" required :options="__('breaches.options.yes_no')" />
                            <x-form.text type="datetime-local" name="lawyer_reviewed_at" :label="__('breaches.fields.lawyer_reviewed_at')" :value="$local($incident->lawyer_reviewed_at)" />
                            <x-form.text name="lawyer_reference" :label="__('breaches.fields.lawyer_reference')" :value="$incident->lawyer_reference" maxlength="200" :help="__('breaches.help.lawyer_reference')" />
                            <x-form.textarea name="decision_reason" :label="__('breaches.fields.decision_reason')" :value="$incident->decision_reason" maxlength="2000" :help="__('breaches.help.decision_reason')" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
                        </form>
                    </details>
                @endif
            </section>

            {{-- Notice to people (workflow step 7) --}}
            @if ($incident->notify_needed === 'yes')
                <section class="card">
                    <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.notice') }}</h2>
                    @if ($incident->notice_approved_at)
                        <p class="mt-2 text-sm">{{ __('breaches.notice_approved', ['name' => $incident->approver?->name ?? '—', 'date' => $at($incident->notice_approved_at)]) }}</p>
                        <p class="text-sm text-gray-600">
                            @foreach (__('breaches.options.notice_status') as $key => $label){{ $label }}: {{ Display::number((string) ($notices[$key] ?? 0)) }}@if (! $loop->last) · @endif @endforeach
                        </p>
                        @if ($smsCounts !== [])
                            <p class="text-sm text-gray-600">{{ __('breaches.sms_states') }}: @foreach (__('breaches.options.sms_status') as $key => $label)@if (($smsCounts[$key] ?? 0) > 0){{ $label }} {{ Display::number((string) $smsCounts[$key]) }} · @endif @endforeach</p>
                            @if (($smsCounts['failed'] ?? 0) > 0)<p class="text-sm text-amber-800">{{ __('breaches.sms_failed_help') }}</p>@endif
                            @if (($smsCounts['waiting'] ?? 0) > 0 && ! $canSms)<p class="text-sm text-amber-800">{{ __('breaches.plan.sms_off') }}</p>@endif
                        @endif
                        @if ($incident->users_notified_at)<p class="text-sm text-emerald-700">{{ __('breaches.notice_finished', ['date' => $at($incident->users_notified_at)]) }}</p>@endif
                        @if ($pending > 0)<p class="text-sm text-amber-800">{{ __('breaches.msg.notices_pending', ['n' => Display::number((string) $pending)]) }}</p>@endif
                        @if ($pending > 0 && ! $closed && $incident->notice_paused_at)
                            <p class="mt-2 text-sm font-medium text-amber-900">{{ __('breaches.notice_held') }}</p>
                            @if ($can['approve'] && ($notices['pending'] ?? 0) > 0)@include('breaches::breaches._plan')@endif
                        @endif
                        @if ($can['approve'] && ! $closed && $pending > 0)
                            <form method="POST" action="{{ route($incident->notice_paused_at ? 'admin.breach_incidents.notice.resume' : 'admin.breach_incidents.notice.pause', $incident) }}" class="mt-3">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn-secondary">{{ $incident->notice_paused_at ? __('breaches.notice_resume') : __('breaches.notice_pause') }}</button>
                            </form>
                        @endif
                    @else
                        <p class="mt-1 text-sm text-gray-600">{{ __('breaches.notice_help') }}</p>
                        @if ($can['update'] && ! $closed)
                            <form method="POST" action="{{ route('admin.breach_incidents.notice.save', $incident) }}" class="mt-3 grid gap-4 sm:grid-cols-2">
                                @csrf @method('PUT')
                                @foreach (array_keys(\App\Modules\Breaches\Support\BreachNotices::PARTS) as $part)
                                    @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $l => $lang)
                                        <x-form.textarea :name="$part.'_'.$l" :label="__('breaches.notice.'.$part).' ('.$lang.')'" :value="$draft[$part.'_'.$l] ?? ''" required />
                                    @endforeach
                                @endforeach
                                <x-form.checkboxes name="channels" :label="__('breaches.fields.channels')" :value="$incident->notice_channels ?: ['in_app', 'push', 'sms']" :options="__('breaches.options.channels')" :help="__('breaches.help.channels')" />
                                <p class="sm:col-span-2 text-xs text-gray-500">{{ __('breaches.sms_preview', ['n' => Display::number((string) $smsSegments), 'left' => Display::number((string) $smsLeft)]) }}</p>
                                <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('breaches.notice_save') }}</button></div>
                            </form>
                        @endif
                        @if ((array) $incident->notice_vars !== [])
                            @php [$title, $body] = \App\Modules\Breaches\Support\BreachMessenger::personText($incident, 'bn'); @endphp
                            <div class="mt-4 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm">
                                <p class="text-xs text-gray-500">{{ __('breaches.preview') }}</p>
                                <p class="mt-1 font-semibold">{{ $title }}</p>
                                <p class="mt-1 whitespace-pre-line">{{ $body }}</p>
                                <p class="mt-3 text-xs text-gray-500">SMS: {{ \App\Modules\Breaches\Support\BreachMessenger::smsText('bn') }}</p>
                                @if ($plan['guardians'] > 0)<p class="mt-1 text-xs text-gray-500">SMS ({{ __('breaches.plan.guardians', ['n' => Display::number((string) $plan['guardians'])]) }}): {{ \App\Modules\Breaches\Support\BreachMessenger::guardianText() }}</p>@endif
                            </div>
                            @if ($can['approve'] && ! $closed)
                                @include('breaches::breaches._plan')
                                <form method="POST" action="{{ route('admin.breach_incidents.notice.approve', $incident) }}" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end"
                                      onsubmit="return confirm(@js(__('breaches.approve_confirm')))">
                                    @csrf
                                    <input type="hidden" name="seen" value="{{ \App\Modules\Breaches\Support\BreachNotices::seal($incident) }}">
                                    <x-form.text name="step_up_code" id="approve_step_up" :label="__('breaches.fields.step_up_code')" inputmode="numeric" autocomplete="one-time-code" required />
                                    <button type="submit" class="btn-primary h-11">{{ __('breaches.notice_approve') }}</button>
                                </form>
                                @unless ($incident->lawyerReviewed())<p class="mt-2 text-sm text-amber-800">{{ __('breaches.msg.lawyer_review_required') }}</p>@endunless
                            @endif
                        @endif
                    @endif
                </section>
            @endif

            {{-- Report to the authority (workflow step 8) --}}
            @if ($incident->report_needed === 'yes')
                <section class="card">
                    <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.report') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('breaches.report_help') }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ route('admin.breach_incidents.report.preview', $incident) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('breaches.report_preview') }}</a>
                        @if ($can['update'])
                            <form method="POST" action="{{ route('admin.breach_incidents.report.generate', $incident) }}">@csrf<button type="submit" class="btn-secondary">{{ __('breaches.report_generate') }}</button></form>
                        @endif
                        @if ($incident->report_path)
                            <a href="{{ route('admin.breach_incidents.report.download', $incident) }}" class="btn-link">{{ __('breaches.report_download', ['date' => $at($incident->report_generated_at)]) }}</a>
                        @endif
                    </div>
                    @if ($incident->reported_to_authority_at)
                        <p class="mt-3 text-sm text-emerald-700">{{ __('breaches.reported_on', ['date' => $at($incident->reported_to_authority_at), 'ref' => $incident->authority_ref ?: '—']) }}</p>
                    @elseif ($can['update'] && $incident->status === 'contained')
                        <form method="POST" action="{{ route('admin.breach_incidents.reported', $incident) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $incident->version }}">
                            <x-form.text type="datetime-local" name="reported_to_authority_at" :label="__('breaches.fields.reported_to_authority_at')" required />
                            <x-form.text name="authority_ref" :label="__('breaches.fields.authority_ref')" maxlength="100" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('breaches.reported_button') }}</button></div>
                        </form>
                    @endif
                </section>
            @endif

            {{-- Close and reopen (workflow steps 10, 11) --}}
            @if ($can['approve'])
                <section class="card">
                    <h2 class="font-semibold text-gray-900">{{ $closed ? __('breaches.sections.closed') : __('breaches.sections.close') }}</h2>
                    @if ($closed)
                        <dl class="mt-3 grid grid-cols-[10rem_1fr] gap-x-3 gap-y-2 text-sm">
                            <dt class="text-gray-500">{{ __('breaches.fields.outcome') }}</dt><dd>{{ __('breaches.options.outcome.'.$incident->outcome) }}</dd>
                            <dt class="text-gray-500">{{ __('breaches.fields.root_cause') }}</dt><dd class="whitespace-pre-line">{{ $incident->root_cause }}</dd>
                            <dt class="text-gray-500">{{ __('breaches.fields.actions_taken') }}</dt><dd class="whitespace-pre-line">{{ $incident->actions_taken }}</dd>
                            <dt class="text-gray-500">{{ __('breaches.fields.lessons') }}</dt><dd class="whitespace-pre-line">{{ $incident->lessons }}</dd>
                            <dt class="text-gray-500">{{ __('breaches.closed_at') }}</dt><dd>{{ $at($incident->closed_at) }} · {{ $incident->closer?->name }}</dd>
                        </dl>
                        <form method="POST" action="{{ route('admin.breach_incidents.reopen', $incident) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $incident->version }}">
                            <x-form.textarea name="reason" id="reopen_reason" :label="__('breaches.fields.reason')" required minlength="10" maxlength="2000" />
                            <x-form.text name="step_up_code" id="reopen_step_up" :label="__('breaches.fields.step_up_code')" inputmode="numeric" autocomplete="one-time-code" required />
                            <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('breaches.reopen_button') }}</button></div>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.breach_incidents.close', $incident) }}" class="mt-3 grid gap-4 sm:grid-cols-2">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $incident->version }}">
                            <x-form.select name="outcome" :label="__('breaches.fields.outcome')" :options="['' => '—'] + __('breaches.options.outcome')" :help="__('breaches.help.outcome')" />
                            <x-form.textarea name="root_cause" :label="__('breaches.fields.root_cause')" :value="$incident->root_cause" maxlength="2000" />
                            <x-form.textarea name="actions_taken" :label="__('breaches.fields.actions_taken')" :value="$incident->actions_taken" maxlength="4000" />
                            <x-form.textarea name="lessons" :label="__('breaches.fields.lessons')" :value="$incident->lessons" maxlength="4000" />
                            <x-form.textarea name="reason" id="close_reason" :label="__('breaches.fields.reason')" maxlength="2000" :help="__('breaches.help.close_reason')" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('breaches.close_button') }}</button></div>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            {{-- Subjects --}}
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.subjects') }}</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach (__('breaches.options.subject_type') as $key => $label)
                        <li class="flex justify-between"><span>{{ $label }}</span><span class="tabular-nums">{{ Display::number((string) ($types[$key] ?? 0)) }}</span></li>
                    @endforeach
                </ul>
                <a href="{{ route('admin.breach_incidents.subjects', $incident) }}" class="btn-link mt-2 inline-block text-sm">{{ __('breaches.subjects_open') }}</a>
            </section>

            {{-- Holds (workflow step 3) --}}
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.holds') }}</h2>
                @if ($incident->log_hold_from)
                    <p class="mt-1 text-sm">{{ __('breaches.log_hold', ['from' => $at($incident->log_hold_from), 'until' => $incident->log_hold_until ? $at($incident->log_hold_until) : __('breaches.until_close')]) }}</p>
                @else
                    <p class="mt-1 text-sm text-gray-600">{{ __('breaches.holds_after_triage') }}</p>
                @endif
                @if ($closed && $can['update'])
                    <form method="POST" action="{{ route('admin.breach_incidents.release_holds', $incident) }}" class="mt-3 space-y-2">
                        @csrf @method('PATCH')
                        <x-form.textarea name="reason" id="release_reason" :label="__('breaches.fields.reason')" required minlength="10" maxlength="2000" />
                        <button type="submit" class="btn-secondary">{{ __('breaches.release_holds') }}</button>
                    </form>
                @endif
            </section>

            {{-- Note --}}
            @if ($can['update'] && ! $closed)
                <section class="card">
                    <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.note') }}</h2>
                    <form method="POST" action="{{ route('admin.breach_incidents.notes', $incident) }}" class="mt-2 space-y-2">
                        @csrf
                        <x-form.textarea name="note" id="note_only" required minlength="10" maxlength="2000" />
                        <button type="submit" class="btn-secondary">{{ __('breaches.note_button') }}</button>
                    </form>
                </section>
            @endif

            {{-- History (append-only, FR-M26.08-03) --}}
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('breaches.sections.history') }}</h2>
                <ol class="mt-2 space-y-3 text-sm">
                    @foreach ($events->reverse() as $event)
                        <li class="border-l-2 border-indigo-200 pl-3">
                            <p class="font-medium text-gray-900">{{ __('breaches.events.'.$event->kind) }}@if (($event->meta['action'] ?? null)) · {{ __('breaches.actions.'.$event->meta['action']) }}@endif</p>
                            <p class="text-xs text-gray-500">{{ $at($event->created_at) }} · {{ $event->actor?->name ?? __('breaches.system') }}</p>
                            @if ($event->body)<p class="mt-1 whitespace-pre-line text-gray-700">{{ $event->body }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </aside>
    </div>
</x-layouts.admin>
