{{-- M81.10 /panel/service_checks: what is needed, what is there, what came back and why. Needs $provider (or null); with one: $isOwner, $papers and $kinds (ProviderChecks), $identity (state or none), $nidNeeded, $skillNeeded, $missing (before it is let in), $stops (after), $grace. Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceProviders\Models\ProviderPaper; use App\Modules\ServiceProviders\Support\ProviderChecks; use App\Modules\ServiceProviders\Support\ProviderRules; use App\Support\Access\Access; use App\Support\Display;
    $t = fn (string $key, array $v = []) => __('service_provider_checks.'.$key, $v);
    $may = Access::allows('commerce.service.profile.manage');
    $day = fn ($at) => $at === null ? '' : Display::date($at->copy()->timezone('Asia/Dhaka'));
    $words = fn (array $keys, string $in) => collect($keys)->map(fn ($k) => __($in.$k))->join(', ');
@endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1>
    <p class="mt-1 mb-3 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @include('service_providers::partials.nav', ['at' => 'checks'])

    @if ($provider === null)
        @include('service_providers::partials.profile_first')
    @else
        @php
            $photoKind = ProviderChecks::photoKind($provider);
            $needPolice = $kinds->filter(fn ($k) => $k['police']);
            $agreed = ProviderChecks::agreed($provider);
        @endphp
        @if ($stops !== [])
            <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ $grace ? $t('grace', ['date' => Display::date($provider->grace_until), 'list' => $words($stops, 'service_provider_checks.stops.')]) : $t('stopped', ['list' => $words($stops, 'service_provider_checks.stops.')]) }}</p>
        @elseif ($missing !== [])
            <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status"><p class="font-medium">{{ $t('left', ['list' => $words($missing, 'service_providers.missing.')]) }}</p>
                @if (in_array($provider->state, ['draft', 'refused'], true))<p class="mt-1">{{ $t('now_send') }} <a href="{{ route('panel.service_provider.show') }}" class="font-medium underline">{{ $t('to_page') }}</a></p>@endif</div>
        @else
            <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">{{ $t('all_done') }}@if (in_array($provider->state, ['draft', 'refused'], true)) <a href="{{ route('panel.service_provider.show') }}" class="font-medium underline">{{ $t('to_page') }}</a>@endif</p>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <section id="identity" class="card">
                <h2 class="flex flex-wrap items-center gap-2 font-semibold">{{ $t('identity.title') }} @include('service_providers::partials.check_state', ['state' => $identity])</h2>
                <p class="mt-1 text-xs text-gray-500">{{ $nidNeeded ? $t('needed') : $t('optional') }}</p>
                <p class="mt-2 text-sm text-gray-700">{{ $t('identity.help') }}@unless ($nidNeeded) {{ $t('identity.off') }}@endunless</p>
                @if ($identity === 'none')
                    @if ($isOwner)<a href="{{ route('account.verify') }}" class="btn-primary mt-3">{{ $t('identity.link') }}</a>@else<p class="mt-2 text-sm text-amber-800">{{ $t('identity.owner_only') }}</p>@endif
                @endif
            </section>

            <section id="photo" class="card">
                @include('service_providers::panel.paper', ['kind' => $photoKind, 'needed' => true, 'help' => $t('photo.'.$photoKind.'_help').' '.$t('photo.who')])
                @if ($papers[$photoKind]['passed'])
                    <div class="mt-4 border-t border-gray-100 pt-3 text-sm">
                        <p class="text-gray-700">{{ $t($provider->photo_public ? 'photo.public_on' : 'photo.public_off') }}</p>
                        @if ($may)<form method="POST" action="{{ route('panel.service_checks.photo_public') }}" class="mt-2">@csrf<input type="hidden" name="public" value="{{ $provider->photo_public ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ $t($provider->photo_public ? 'photo.make_private' : 'photo.make_public') }}</button></form>@endif
                    </div>
                @endif
            </section>

            <section id="experience" class="card">
                <h2 class="flex flex-wrap items-center gap-2 font-semibold">{{ $t('experience.title') }} @include('service_providers::partials.check_state', ['state' => $provider->experience_years === null ? 'none' : 'passed'])</h2>
                <p class="mt-1 text-xs text-gray-500">{{ $t('needed') }}</p>
                <p class="mt-2 text-sm text-gray-700">{{ $provider->experience_years === null ? $t('experience.none') : ($provider->experience_years === 0 ? $t('experience.less') : $t('experience.years', ['count' => Display::number($provider->experience_years)])) }}
                    @if ($provider->experience_years === null)<a href="{{ route('panel.service_provider.show') }}#experience_years" class="font-medium text-emerald-700 underline">{{ $t('experience.link') }}</a>@endif</p>
            </section>

            <section id="skill" class="card">
                <h2 class="font-semibold">{{ $t('skill.title') }}</h2>
                <p class="mt-1 text-xs text-gray-500">{{ $skillNeeded ? $t('needed') : $t('skill.not_needed') }}</p>
                <p class="mt-2 text-sm text-gray-700">{{ $t('skill.help') }}</p>
                @if ($kinds->isEmpty())
                    <p class="mt-2 text-sm text-gray-600">{{ $t('skill.none') }} <a href="{{ route('panel.service_prices.index') }}" class="font-medium text-emerald-700 underline">{{ $t('skill.link') }}</a></p>
                @else
                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        @foreach ($kinds as $k)
                            <li class="py-2">
                                <p class="flex flex-wrap items-center gap-2"><span class="font-medium">{{ $k['kind']->label() }}</span> @include('service_providers::partials.check_state', ['state' => $k['state']])</p>
                                @if ($provider->isActive())<p class="mt-0.5 text-xs {{ $k['open'] ? 'text-emerald-700' : 'text-amber-800' }}">{{ $k['open'] ? $t('skill.open') : $t('skill.closed.'.$k['closed']) }}</p>@endif
                                @if ($k['skill']?->checked_at)<p class="mt-0.5 text-xs text-gray-500">{{ $t('skill.how.'.$k['skill']->how) }}, {{ $day($k['skill']->checked_at) }}</p>@endif
                                @if ($k['skill']?->note)<p class="mt-0.5 break-words text-gray-700">{{ $k['skill']->note }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section id="police" class="card">
                @php
                    $ok = $papers['police']['passed'];
                    $dates = $ok === null ? [] : ['date' => Display::date($ok->issued_on), 'until' => Display::date(ProviderChecks::policeUntil($ok)), 'days' => Display::number(ProviderRules::get('police_ask_days')), 'months' => Display::number(ProviderRules::get('police_months'))];
                @endphp
                @include('service_providers::panel.paper', ['kind' => 'police', 'needed' => $needPolice->isNotEmpty(), 'mark' => true, 'help' => $t('police.help', ['months' => Display::number(ProviderRules::get('police_months'))]).($needPolice->isEmpty() ? '' : ' '.$t('police.needed', ['list' => $needPolice->map(fn ($k) => $k['kind']->label())->join(', ')])),
                    'about' => $ok === null ? null : (ProviderChecks::policeGood($ok) ? $t($needPolice->isEmpty() ? 'police.until' : 'police.until_needed', $dates) : $t('police.over', $dates))])
            </section>

            <section id="trade" class="card">
                @include('service_providers::panel.paper', ['kind' => 'trade', 'needed' => false, 'help' => $t('trade.help')])
            </section>

            <section id="terms" class="card">
                <h2 class="flex flex-wrap items-center gap-2 font-semibold">{{ $t('terms.title') }} @include('service_providers::partials.check_state', ['state' => $agreed ? 'passed' : 'none'])</h2>
                <p class="mt-2 text-sm text-gray-700">{{ $agreed ? $t('terms.agreed', ['date' => $day($provider->terms_at)]) : $t($provider->terms_at === null ? 'terms.none' : 'terms.changed') }} <a href="{{ route('services.provider_terms') }}" class="font-medium text-emerald-700 underline">{{ $t('terms.read') }}</a></p>
                @if (! $agreed && $may && $isOwner)
                    <form method="POST" action="{{ route('panel.service_checks.terms') }}" class="mt-3 text-sm">@csrf
                        <label class="flex items-start gap-2"><input type="checkbox" name="terms" value="1" class="mt-0.5 size-5 rounded border-gray-300 text-emerald-600"><span>{{ $t('terms.agree') }}</span></label>
                        <button type="submit" class="btn-primary mt-3">{{ $t('terms.button') }}</button>
                    </form>
                @endif
            </section>

            <section class="card">
                <h2 class="font-semibold">{{ $t('keep_title') }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ($t('keep', ['passed' => Display::number(ProviderRules::get('keep_paper_days')), 'refused' => Display::number(ProviderRules::get('keep_refused_days'))]) as $line)<li>{{ $line }}</li>@endforeach</ul>
            </section>
        </div>
    @endif
</x-layouts.panel>
