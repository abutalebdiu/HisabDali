{{-- M81.10 On a provider's page at the admin: who the owner is, papers, skill for each kind of service, police clearance, terms, and time to catch up. Pictures open only by a press, and each is in the change log. Needs $provider, $papers, $kinds, $identity (?IdentityCheck), $left, $stops, $own, $check (may decide), $time. Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceProviders\Models\ProviderPaper; use App\Modules\ServiceProviders\Models\ProviderSkill; use App\Modules\ServiceProviders\Support\ProviderChecks; use App\Support\Access\Access as Rights; use App\Support\Display;
    $c = fn (string $key, array $v = []) => __('service_provider_checks.'.$key, $v);
    $act = $check && ! $own;
    $grace = ProviderChecks::inGrace($provider);
@endphp
<section id="checks" class="card">
    <h2 class="font-semibold">{{ $c('admin.title') }}</h2>
    @if ($left !== [])<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $c('admin.left', ['list' => collect($left)->map(fn ($m) => __('service_providers.missing.'.$m))->join(', ')]) }}</p>@endif
    @if ($stops !== [])<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $c('admin.stops', ['list' => collect($stops)->map(fn ($m) => $c('stops.'.$m))->join(', ')]) }}</p>@endif
    @if ($provider->grace_until)
        <p class="mt-2 text-sm text-gray-700">{{ $c($grace ? 'admin.grace' : 'admin.grace_over', ['date' => Display::date($provider->grace_until)]) }}</p>
    @endif
    @if ($act && ($provider->grace_until || $stops !== []))
        <form method="POST" action="{{ route('admin.service_providers.grace', $provider) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf
            <x-form.date name="grace_until" :label="$c('fields.grace_until')" :value="$provider->grace_until?->toDateString()" />
            <button type="submit" class="btn-secondary">{{ $c('admin.grace_change') }}</button>
        </form>
    @endif
    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
        <dt class="text-gray-500">{{ $c('admin.identity') }}</dt>
        <dd>@include('service_providers::partials.check_state', ['state' => $identity?->state ?? 'none'])@if ($identity && Rights::allows('admin.identity.review')) <a href="{{ route('admin.identity_checks.show', $identity) }}" class="text-indigo-700 hover:underline">{{ $c('admin.identity_queue') }}</a>@endif</dd>
        <dt class="text-gray-500">{{ $c('experience.title') }}</dt><dd>{{ $provider->experience_years === null ? $c('experience.none') : ($provider->experience_years === 0 ? $c('experience.less') : $c('experience.years', ['count' => Display::number($provider->experience_years)])) }}</dd>
        <dt class="text-gray-500">{{ $c('admin.terms') }}</dt><dd>{{ $provider->terms_at ? $time($provider->terms_at).' ('.Display::digits((string) $provider->terms_version).')' : '-' }}</dd>
    </dl>
</section>

<section id="papers" class="card">
    @if ($papers->isEmpty())
        <p class="text-sm text-gray-600">{{ $c('admin.no_papers') }}</p>
    @else
        @if ($check)<p class="mb-2 text-xs text-gray-500">{{ $c('admin.look_note') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($papers as $paper)
                <li class="py-3">
                    <p class="flex flex-wrap items-center gap-2"><span class="font-medium">{{ $c('papers.'.$paper->kind) }}</span> @include('service_providers::partials.check_state', ['state' => $paper->state])<span class="text-xs text-gray-500">{{ $time($paper->sent_at) }}</span>
                        @if ($check && $paper->file_path)<a href="{{ route('admin.service_providers.paper', [$provider, $paper->id]) }}" target="_blank" rel="noopener noreferrer" class="text-indigo-700 hover:underline">{{ $c('admin.open_picture') }}</a>@endif</p>
                    @if ($paper->issued_on)<p class="mt-1">{{ $c('fields.issued_on') }}: {{ Display::date($paper->issued_on) }}</p>@endif
                    @if ($check && $paper->number)<p class="mt-1">{{ $c('fields.number') }}: <span class="font-mono">{{ $paper->number }}</span></p>@endif
                    @if ($paper->file_path === null)<p class="mt-1 text-xs text-gray-500">{{ $c('picture_gone') }}</p>@elseif ($paper->purge_on)<p class="mt-1 text-xs text-gray-500">{{ $c('picture_goes', ['date' => Display::date($paper->purge_on)]) }}</p>@endif
                    @if ($paper->reason)<p class="mt-1 text-gray-700">{{ $c('reasons.'.$paper->reason) }} {{ $paper->note }}</p>@endif
                    @if ($act && $paper->state === ProviderPaper::WAITING)
                        <p class="mt-2 text-gray-600">{{ $c('admin.look.'.$paper->kind) }}</p>
                        <div class="mt-2 flex flex-wrap items-start gap-4">
                            <form method="POST" action="{{ route('admin.service_providers.paper_pass', [$provider, $paper->id]) }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $c('admin.pass') }}</button></form>
                            <form method="POST" action="{{ route('admin.service_providers.paper_refuse', [$provider, $paper->id]) }}" class="flex flex-1 flex-wrap items-start gap-2" novalidate>@csrf
                                <select name="reason" class="input !w-auto" aria-label="{{ $c('fields.reason') }}">@foreach (ProviderPaper::REASONS as $reason)<option value="{{ $reason }}">{{ $c('reasons.'.$reason) }}</option>@endforeach</select>
                                <input type="text" name="note" maxlength="500" class="input min-w-48 flex-1" placeholder="{{ $c('fields.note') }}" aria-label="{{ $c('fields.note') }}">
                                <button type="submit" class="btn-danger">{{ $c('admin.refuse') }}</button>
                            </form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @foreach (['reason', 'note'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
    @endif
</section>

<section id="skill" class="card">
    <h2 class="font-semibold">{{ $c('skill.title') }}</h2>
    <p class="mt-1 text-sm text-gray-600">{{ $c('admin.skill_help') }}</p>
    <ul class="mt-2 divide-y divide-gray-100 text-sm">
        @foreach ($kinds as $id => $k)
            <li class="py-3">
                <p class="flex flex-wrap items-center gap-2"><span class="font-medium">{{ $k['kind']->label() }}</span> @include('service_providers::partials.check_state', ['state' => $k['state']])@if ($k['police'])<span class="text-xs text-gray-600">{{ $c('admin.police_needed') }}</span>@endif</p>
                @if ($k['state'] === ProviderSkill::OLD)<p class="mt-1 text-gray-600">{{ $c('admin.not_checked_old') }}</p>@endif
                @if ($k['skill']?->checked_at)<p class="mt-1 text-gray-600">{{ $c('admin.checked', ['how' => $c('skill.how.'.$k['skill']->how), 'name' => $k['skill']->checker?->name ?? '-', 'date' => $time($k['skill']->checked_at)]) }}@if ($k['skill']->note)<span class="block break-words">{{ $k['skill']->note }}</span>@endif</p>@endif
                @if ($act)
                    <details class="mt-2" @if (in_array($k['state'], [ProviderSkill::WAITING, ProviderSkill::OLD], true)) open @endif>
                        <summary class="cursor-pointer text-indigo-700">{{ $c($k['skill']?->checked_at ? 'admin.skill_again' : 'admin.skill_save') }}</summary>
                        <form method="POST" action="{{ route('admin.service_providers.skill', $provider) }}" class="mt-2 grid gap-2 sm:grid-cols-[10rem_8rem_1fr_auto]" novalidate>@csrf
                            <input type="hidden" name="kind" value="{{ $id }}">
                            <select name="how" class="input" aria-label="{{ $c('fields.how') }}">@foreach (ProviderSkill::HOW as $how)<option value="{{ $how }}">{{ $c('skill.how.'.$how) }}</option>@endforeach</select>
                            <select name="result" class="input" aria-label="{{ $c('fields.result') }}"><option value="">{{ __('ui.select_one') }}</option>@foreach ($c('admin.skill_results') as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                            <input type="text" name="note" maxlength="500" class="input" placeholder="{{ $c('admin.skill_note') }}" aria-label="{{ $c('fields.note') }}">
                            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $c('admin.skill_save') }}</button>
                        </form>
                    </details>
                @endif
            </li>
        @endforeach
    </ul>
    @foreach (['kind', 'how', 'result'] as $field) @error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
    @error('note')<p class="error">{{ $message }}</p>@enderror
</section>
