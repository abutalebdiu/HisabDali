{{--
    M80.13 One identity check (/admin/identity_checks/{id}): what was typed beside the three pictures. The NID number is never
    written out; the admin types what the picture says and the server compares. Each picture loaded is in the change log.
    Needs $check, $papers (by kind), $same, $before, $changed, $own. Added by hand (batch 22).
--}}
@php
    use App\Modules\IdentityChecks\Models\IdentityCheck; use App\Modules\IdentityChecks\Models\IdentityPaper; use App\Support\Audit\Mask; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '-';
    $birth = (string) $check->birth_date;
    $reasons = fn (array $keys) => array_intersect_key(__('identity_checks.reasons'), array_flip($keys));
    $gone = $check->name === null && $check->nid_last4 === null;
@endphp
<x-layouts.admin :title="__('identity_checks.title').' '.$check->number">
    <a href="{{ route('admin.identity_checks.index', ['status' => $check->state]) }}" class="btn-link !px-0 !text-indigo-700">← {{ __('identity_checks.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $check->user?->name }}</h1><span class="font-mono text-sm text-gray-500">{{ $check->number }}</span>
        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs">{{ $check->stateLabel() }}</span>
    </div>
    @if ($own)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('identity_checks.admin.self') }}</p>@endif
    @if ($changed['name'])<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('identity_checks.admin.changed_name', ['name' => $check->account_name]) }}</p>@endif
    @if ($changed['mobile'])<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('identity_checks.admin.changed_mobile', ['last4' => Display::digits((string) $check->account_mobile_last4)]) }}</p>@endif
    @if ($same->isNotEmpty())
        <div class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-900"><p class="font-medium">{{ __('identity_checks.admin.same') }}</p>
            <ul class="list-disc pl-5">@foreach ($same as $other)<li><a href="{{ route('admin.identity_checks.show', $other) }}" class="underline">{{ $other->user?->name }} ({{ $other->number }})</a>: {{ $other->stateLabel() }}, {{ $time($other->sent_at) }}</li>@endforeach</ul></div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
                    <dt class="text-gray-500">{{ __('identity_checks.admin.account') }}</dt><dd>{{ $check->user?->name }}</dd>
                    <dt class="text-gray-500">{{ __('identity_checks.admin.mobile') }}</dt><dd>{{ Display::digits((string) Mask::mobile((string) $check->user?->mobile)) }}</dd>
                    @if ($gone)
                        <dt class="text-gray-500">{{ __('identity_checks.fields.nid') }}</dt><dd>{{ __('identity_checks.admin.gone') }}</dd>
                    @else
                        <dt class="text-gray-500">{{ __('identity_checks.admin.as_nid') }}</dt><dd class="text-base font-semibold">{{ $check->name }}</dd>
                        <dt class="text-gray-500">{{ __('identity_checks.fields.birth_date') }}</dt><dd class="text-base font-semibold">{{ $birth === '' ? '-' : Display::digits(implode('-', array_reverse(explode('-', $birth)))) }}</dd>
                        <dt class="text-gray-500">{{ __('identity_checks.fields.nid') }}</dt><dd>{{ Display::digits((string) $check->maskedSensitive('nid')) }}</dd>
                    @endif
                    <dt class="text-gray-500">{{ __('identity_checks.admin.sent') }}</dt><dd>{{ $time($check->sent_at) }}</dd>
                    @if ($check->decided_at)<dt class="text-gray-500">{{ __('identity_checks.admin.decided') }}</dt><dd>{{ $check->decider && ! $check->ended_at ? __('identity_checks.admin.by', ['name' => $check->decider->name, 'time' => $time($check->decided_at)]) : $time($check->decided_at) }}</dd>@endif
                    @if ($check->ended_at)<dt class="text-gray-500">{{ __('identity_checks.admin.ended') }}</dt><dd>{{ $check->decider ? __('identity_checks.admin.by', ['name' => $check->decider->name, 'time' => $time($check->ended_at)]) : $time($check->ended_at) }}</dd>@endif
                    @if ($check->reason)<dt class="text-gray-500">{{ __('identity_checks.admin.why') }}</dt><dd>{{ $check->reasonLabel() }}@if ($check->note)<span class="block text-gray-600">{{ $check->note }}</span>@endif</dd>@endif
                </dl>
            </section>
            <section class="card">
                <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 class="font-semibold">{{ __('identity_checks.admin.pictures') }}</h2>@if ($check->purge_on)<span class="text-xs text-gray-500">{{ __('identity_checks.admin.purge'.($check->isVerified() ? '' : '_all'), ['date' => Display::date($check->purge_on)]) }}</span>@endif</div>
                @if ($papers->isEmpty())
                    <p class="mt-2 text-sm text-gray-600">{{ __('identity_checks.admin.pictures_gone') }}</p>
                @else
                    <div class="mt-3 grid gap-3 md:grid-cols-3">
                        @foreach (IdentityPaper::KINDS as $kind)
                            @continue(! $papers->has($kind))
                            @php $url = route('admin.identity_checks.paper', [$check, $kind]); @endphp
                            <figure class="min-w-0">
                                <img src="{{ $url }}" alt="{{ __('identity_checks.papers.'.$kind) }}" class="h-64 w-full rounded-lg border border-gray-200 bg-gray-50 object-contain">
                                <figcaption class="mt-1 text-xs text-gray-600">{{ __('identity_checks.papers.'.$kind) }} · <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="text-indigo-700 hover:underline">{{ __('identity_checks.admin.open_big') }}</a></figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
            </section>
            @if ($before->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="mb-2 font-semibold">{{ __('identity_checks.admin.before') }}</h2>
                    <ul class="space-y-1">@foreach ($before as $old)<li><a href="{{ route('admin.identity_checks.show', $old) }}" class="text-indigo-700 hover:underline">{{ $old->number }}</a>: {{ $old->stateLabel() }}, {{ $time($old->sent_at) }}@if ($old->reason). {{ $old->reasonLabel() }}@endif</li>@endforeach</ul>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            @if ($check->isWaiting() && ! $own)
                <form method="POST" action="{{ route('admin.identity_checks.verify', $check) }}" class="card space-y-3" autocomplete="off" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('identity_checks.admin.verify') }}</h2>
                    <ul class="list-disc space-y-1 pl-5 text-sm text-gray-600">@foreach (__('identity_checks.admin.look') as $line)<li>{{ $line }}</li>@endforeach</ul>
                    <x-form.text name="nid_no" :label="__('identity_checks.admin.nid_type')" :help="__('identity_checks.admin.nid_type_help')" inputmode="numeric" autocomplete="off" maxlength="25" required />
                    <x-form.checkbox name="same_person" :label="__('identity_checks.admin.same_person')" />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('identity_checks.admin.verify') }}</button>
                </form>
            @endif
            @if (($check->isWaiting() || $check->isVerified()) && ! $own)
                @php $step = $check->isWaiting() ? 'refuse' : 'end'; @endphp
                <form method="POST" action="{{ route('admin.identity_checks.'.$step, $check) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('identity_checks.admin.'.$step) }}</h2>
                    <x-form.select name="reason" :label="__('identity_checks.fields.reason')" :options="$reasons($step === 'refuse' ? IdentityCheck::REFUSE : IdentityCheck::END)" required />
                    <x-form.textarea name="note" :label="__('identity_checks.fields.note')" :help="__('identity_checks.admin.note_help')" maxlength="300" rows="2" />
                    <button type="submit" class="btn-danger">{{ __('identity_checks.admin.'.$step) }}</button>
                </form>
            @endif
        </aside>
    </div>
</x-layouts.admin>
