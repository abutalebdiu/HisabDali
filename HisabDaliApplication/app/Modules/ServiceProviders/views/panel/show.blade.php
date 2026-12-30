{{-- M81.02, M81.03 The provider's page of the business (/panel/service_provider). Needs $business, $provider (or null), $missing, $agreed, $isOwner and $stops (M81.10), $district (whose upazilas are shown), $chosen (district => upazilas, null in it = the whole one). Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceProviders\Models\Provider; use App\Support\Access\Access; use App\Support\Site\Upazilas;
    $may = Access::allows('commerce.service.profile.manage');
    $f = fn (string $key) => __('service_providers.fields.'.$key);
    $checks = route('panel.service_checks.index');
    $links = ['price' => route('panel.service_prices.index'), 'area' => '#areas', 'time' => route('panel.service_times.index'), 'identity' => $checks.'#identity', 'photo' => $checks.'#photo', 'experience' => '#experience_years', 'police' => $checks.'#police'];
    $own = fn (?int $paisa) => $paisa === null ? null : preg_replace('/\.00$/', '', Money::toTaka($paisa));
@endphp
<x-layouts.panel :title="__('service_providers.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('service_providers.title') }}</h1>
    <p class="mt-1 mb-3 max-w-3xl text-sm text-gray-600">{{ __('service_providers.intro') }}</p>
    @include('service_providers::partials.nav', ['at' => 'provider'])

    @if ($provider !== null)
        <section class="card mb-4" aria-labelledby="state-title">
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="state-title" class="font-semibold">{{ __('service_providers.parts.state') }}</h2>
                @include('service_providers::partials.state')
                <span class="font-mono text-xs text-gray-500">{{ $provider->number }}</span>
            </div>
            <p class="mt-2 text-sm text-gray-700">{{ __('service_providers.state_help.'.$provider->state) }}</p>
            @if ($provider->reason)<p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-900">{{ __('service_providers.fields.reason') }}: {{ $provider->reason }}</p>@endif
            @if ($provider->resting && $provider->isActive())<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_providers.resting_on') }}</p>@endif
            @includeIf('service_bills::partials.stopped')
            @if ($provider->old_name)<p class="mt-2 text-sm text-gray-600">{{ __('service_providers.renamed_note', ['name' => $provider->old_name]) }}</p>@endif
            @if ($missing !== [])
                <div class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <p class="font-medium">{{ __($provider->isActive() ? 'service_providers.missing_active' : 'service_providers.missing_title') }}</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($missing as $one)<li><a href="{{ $links[$one] }}" class="underline">{{ __('service_providers.missing.'.$one) }}</a></li>@endforeach</ul>
                </div>
            @endif
            @if ($stops !== [])<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $provider->grace_until?->toDateString() >= now('Asia/Dhaka')->toDateString() ? __('service_provider_checks.grace', ['date' => App\Support\Display::date($provider->grace_until), 'list' => collect($stops)->map(fn ($s) => __('service_provider_checks.stops.'.$s))->join(', ')]) : __('service_provider_checks.stopped', ['list' => collect($stops)->map(fn ($s) => __('service_provider_checks.stops.'.$s))->join(', ')]) }} <a href="{{ $checks }}" class="font-medium underline">{{ __('service_provider_checks.title') }}</a></p>@endif
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($may && $missing === [] && in_array($provider->state, [Provider::DRAFT, Provider::REFUSED], true))
                    <form method="POST" action="{{ route('panel.service_provider.send') }}" class="w-full">@csrf
                        @if (! $agreed)
                            <label class="mb-3 flex items-start gap-2 text-sm"><input type="checkbox" name="terms" value="1" @disabled(! $isOwner) class="mt-0.5 size-5 rounded border-gray-300 text-emerald-600"><span>{{ __('service_provider_checks.terms.agree') }} <a href="{{ route('services.provider_terms') }}" class="text-emerald-700 underline">{{ __('service_provider_checks.terms.read') }}</a>@unless ($isOwner) <span class="block text-amber-800">{{ __('service_providers.errors.terms_owner') }}</span>@endunless</span></label>
                        @endif
                        <button type="submit" class="btn-primary">{{ __($provider->state === Provider::REFUSED ? 'service_providers.send_again' : 'service_providers.send') }}</button></form>
                @endif
                @if ($may && $provider->isActive())
                    <form method="POST" action="{{ route('panel.service_provider.rest') }}">@csrf<input type="hidden" name="resting" value="{{ $provider->resting ? 0 : 1 }}"><button type="submit" class="{{ $provider->resting ? 'btn-primary' : 'btn-secondary' }}">{{ __($provider->resting ? 'service_providers.work' : 'service_providers.rest') }}</button></form>
                @endif
                <a href="{{ route('services.provider', $provider->slug) }}" class="btn-secondary">{{ __('service_providers.see_public') }}</a>
            </div>
        </section>
    @endif

    <section class="card mb-4" aria-labelledby="profile-title">
        <h2 id="profile-title" class="mb-3 font-semibold">{{ __('service_providers.parts.profile') }}</h2>
        <form method="POST" action="{{ route('panel.service_provider.save') }}" novalidate>
            @csrf @method('PUT')
            <fieldset @disabled(! $may) class="grid gap-4 sm:grid-cols-2">
                <x-form.text name="name" :label="$f('name')" :value="$provider?->name ?? $business->name" :help="__('service_providers.help.name')" maxlength="100" required />
                <x-form.select name="kind" :label="$f('kind')" :options="__('service_providers.kinds')" :value="$provider?->kind" required />
                <div>
                    <label for="district" class="label">{{ $f('district') }} <span class="text-red-600">*</span></label>
                    @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $provider?->district ?? $business->district), 'required' => true, 'placeholder' => __('location.district_first'), 'class' => 'input'.($errors->has('district') ? ' input-error' : '')])
                    <p class="help">{{ __('service_providers.help.district') }}</p>
                    @error('district')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="upazila" class="label">{{ $f('upazila') }} <span class="text-red-600">*</span></label>
                    @include('site.partials.upazila-select', ['id' => 'upazila', 'name' => 'upazila', 'districtId' => 'district', 'selected' => old('upazila', $provider?->upazila ?? $business->upazila), 'required' => true, 'class' => 'input'.($errors->has('upazila') ? ' input-error' : '')])
                    @error('upazila')<p class="error">{{ $message }}</p>@enderror
                </div>
                <x-form.number name="experience_years" :label="$f('experience_years')" :value="$provider?->experience_years" :decimals="0" />
                <x-form.number name="at_once" :label="$f('at_once')" :value="$provider?->at_once ?? 1" :decimals="0" :help="__('service_providers.help.at_once')" required />
                <x-form.number name="visit" :label="$f('visit')" :value="$own($provider?->visit_paisa)" :help="__('service_providers.help.visit')" />
                <x-form.textarea name="about" :label="$f('about')" :value="$provider?->about" :help="__('service_providers.help.about')" maxlength="1000" />
                @if ($may)<div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('service_providers.save') }}</button></div>@endif
            </fieldset>
        </form>
    </section>

    @if ($provider !== null)
        <section id="areas" class="card mb-4" aria-labelledby="areas-title">
            <h2 id="areas-title" class="font-semibold">{{ __('service_providers.parts.areas') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('service_providers.area.help') }}</p>
            @if ($chosen === [])
                <p class="mt-3 text-sm text-gray-600">{{ __('service_providers.area.none') }}</p>
            @else
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($chosen as $key => $upazilas)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-sm">
                            <span class="min-w-0 flex-1">{{ in_array(null, $upazilas, true) ? __('service_providers.whole_district', ['district' => Provider::districtLabel($key)]) : Provider::districtLabel($key).': '.collect($upazilas)->map(fn ($u) => Upazilas::label($key, $u))->join(', ') }}</span>
                            @if ($may)
                                <a href="{{ route('panel.service_provider.show', ['area' => $key]) }}#areas" class="text-emerald-700 hover:underline">{{ __('service_providers.area.change') }}</a>
                                <form method="POST" action="{{ route('panel.service_provider.areas') }}">@csrf @method('PUT')<input type="hidden" name="area_district" value="{{ $key }}"><input type="hidden" name="remove" value="1"><button type="submit" class="text-rose-700 hover:underline">{{ __('service_providers.area.remove') }}</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($may)
                <form method="GET" action="{{ route('panel.service_provider.show') }}#areas" class="mt-4 flex flex-wrap items-end gap-2">
                    <div class="w-full sm:w-72">
                        <label for="area" class="label">{{ __('service_providers.area.pick') }}</label>
                        @include('site.partials.location-select', ['id' => 'area', 'name' => 'area', 'selected' => $district, 'required' => true, 'placeholder' => __('location.district_first'), 'class' => 'input'])
                    </div>
                    <button type="submit" class="btn-secondary">{{ __('service_providers.area.open') }}</button>
                </form>
                @if ($district !== null)
                    @php $now = array_map(fn ($u) => $u === null ? null : Upazilas::current($district, $u), $chosen[$district] ?? []); $boxes = \App\Support\TickBox::picked('upazilas', array_filter($now)); @endphp
                    <form method="POST" action="{{ route('panel.service_provider.areas') }}" class="mt-4 rounded-xl border border-gray-200 p-4">
                        @csrf @method('PUT')
                        <input type="hidden" name="area_district" value="{{ $district }}">
                        <label class="flex items-center gap-2 font-medium">{{ \App\Support\TickBox::mark('whole') }}<input type="checkbox" name="whole" value="1" @checked(\App\Support\TickBox::on('whole', $now === [] || in_array(null, $now, true))) class="size-4 rounded border-gray-300 text-emerald-600">{{ __('service_providers.whole_district', ['district' => Provider::districtLabel($district)]) }}</label>
                        <p class="mt-3 mb-2 text-sm text-gray-600">{{ __('service_providers.area.or') }}</p>
                        {{ \App\Support\TickBox::mark('upazilas') }}
                        <div class="grid grid-cols-1 gap-2 min-[380px]:grid-cols-2 sm:grid-cols-3">
                            @foreach (Upazilas::names($district) as $name)
                                <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm"><input type="checkbox" name="upazilas[]" value="{{ $name }}" @checked(in_array($name, $boxes, true)) class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600"><span>{{ Upazilas::label($district, $name) }}</span></label>
                            @endforeach
                        </div>
                        <button type="submit" class="btn-primary mt-4">{{ __('service_providers.area.save', ['district' => Provider::districtLabel($district)]) }}</button>
                    </form>
                    <script>
                        // Picking an upazila means: not the whole district.
                        (() => {
                            const whole = document.querySelector('#areas input[name="whole"]');
                            const some = [...document.querySelectorAll('#areas input[name="upazilas[]"]')];
                            some.forEach((box) => box.addEventListener('change', () => { if (box.checked) whole.checked = false; }));
                            whole.addEventListener('change', () => { if (whole.checked) some.forEach((box) => { box.checked = false; }); });
                        })();
                    </script>
                @endif
            @endif
        </section>
    @endif
</x-layouts.panel>
