{{--
    M37.02 One driver (/panel/drivers/{id}). NID and licence number are
    masked; they show whole for one view after transport.vehicle.driver.kyc
    and a reason, and only that right gives links to pictures of papers.
    Needs $driver, $revealed, $seesDuties, $duties, $warnings, $owes (paisa
    or null). Added by hand (batch 21).
--}}
@php
    use App\Modules\Drivers\Models\DriverPaper; use App\Modules\Drivers\Support\Drivers; use App\Support\Access\Access; use App\Support\Display;
    $local = fn (?string $m) => $m && str_starts_with($m, '+88') ? substr($m, 3) : $m;
    $kyc = Access::allows('transport.vehicle.driver.kyc');
    $own = $driver->papers->whereNull('guarantor_id')->keyBy('kind');
    $photo = $own->get(DriverPaper::PHOTO);
    $f = fn (string $key) => __('drivers.fields.'.$key);
    $today = now('Asia/Dhaka')->toDateString();
    $hasNumbers = $driver->nid_last4 || $driver->licence_last4 || $driver->guarantors->contains(fn ($g) => $g->nid_last4 !== null);
@endphp
<x-layouts.panel :title="$driver->displayName()">
    <a href="{{ route('panel.drivers.index') }}" class="btn-link !px-0">← {{ __('drivers.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            @if ($photo)<img src="{{ route('panel.drivers.paper', [$driver, $photo]) }}" alt="{{ $driver->displayName() }}" class="h-16 w-16 rounded-xl object-cover">@endif
            <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $driver->displayName() }}</h1><p class="text-sm text-gray-600">{{ __('drivers.statuses.'.$driver->status) }} · {{ __('drivers.joined', ['day' => Display::date($driver->joined_on)]) }}</p></div>
        </div>
        @allowed('transport.vehicle.driver.manage')<a href="{{ route('panel.drivers.edit', $driver) }}" class="btn-primary">{{ __('ui.edit') }}</a>@endallowed
    </div>
    @if ($driver->isLeft())<p class="mb-4 rounded-lg bg-gray-100 px-3 py-2 text-sm">{{ __('drivers.left_on', ['day' => Display::date($driver->left_on)]) }}: {{ $driver->left_reason }} {{ $driver->purged_at ? __('drivers.purged', ['day' => Display::date($driver->purged_at->timezone('Asia/Dhaka'))]) : ((int) Drivers::setting('purge_months') > 0 ? __('drivers.purge_note', ['months' => Display::number(Drivers::setting('purge_months'))]) : '') }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($seesDuties)
                <section class="card" aria-labelledby="duty-title">
                    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                        <h2 id="duty-title" class="font-semibold">{{ __('drivers.duties') }}</h2>
                        @if (! $driver->isLeft())@allowed('transport.vehicle.duty.manage')<a href="{{ route('panel.vehicle_duties.create', ['driver_id' => $driver->getKey()]) }}" class="btn-secondary !py-1">{{ __('vehicle_duties.new') }}</a>@endallowed @endif
                    </div>
                    @if ($duties->isEmpty())<p class="text-sm text-gray-600">{{ __('drivers.no_duties') }}</p>@else @include('drivers::partials.duty_list', ['duties' => $duties, 'warnings' => $warnings, 'show' => 'vehicle'])@endif
                </section>
            @endif

            {{-- Batch 24 (M37.06). --}}
            @includeIf('vehicle_incidents::partials.driver', ['driver' => $driver])

            <section class="card" aria-labelledby="licence-title">
                <h2 id="licence-title" class="mb-3 font-semibold">{{ __('drivers.parts.licence') }}</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-600">{{ $f('licence') }}</dt><dd>{{ $driver->licence_last4 ? Display::digits($revealed ? (string) $driver->licence : (string) $driver->maskedSensitive('licence')) : '—' }}</dd>
                    <dt class="text-gray-600">{{ $f('licence_ends_on') }}</dt><dd>@include('drivers::partials.licence_state', ['ends' => $driver->licence_ends_on, 'written' => $driver->hasLicence()])</dd>
                    @if ($driver->licence_class)<dt class="text-gray-600">{{ $f('licence_class') }}</dt><dd>{{ __('drivers.classes.'.$driver->licence_class) }}@if ($driver->licence_pro !== null) · {{ __('drivers.pro.'.(int) $driver->licence_pro) }}@endif</dd>@endif
                </dl>
            </section>

            <section class="card" aria-labelledby="private-title">
                <h2 id="private-title" class="mb-3 font-semibold">{{ __('drivers.parts.private') }}</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-600">{{ $f('mobile') }}</dt><dd>@if ($driver->party?->mobile)<a href="tel:{{ $driver->party->mobile }}" class="btn-link !px-0">{{ Display::digits($local($driver->party->mobile)) }}</a>@else — @endif</dd>
                    <dt class="text-gray-600">{{ $f('nid') }}</dt><dd>{{ $driver->nid_last4 ? Display::digits($revealed ? (string) $driver->nid : (string) $driver->maskedSensitive('nid')) : '—' }}</dd>
                    @if ($driver->father_name)<dt class="text-gray-600">{{ $f('father_name') }}</dt><dd>{{ $driver->father_name }}</dd>@endif
                    @if ($kyc || Access::allows('transport.vehicle.driver.manage'))
                        @if ($driver->address)<dt class="text-gray-600">{{ $f('address') }}</dt><dd>{{ $driver->address }}</dd>@endif
                        @if ($driver->birth_date)<dt class="text-gray-600">{{ $f('birth_date') }}</dt><dd>{{ Display::date(\Carbon\CarbonImmutable::parse($driver->birth_date)) }}</dd>@endif
                    @endif
                    <dt class="text-gray-600">{{ __('drivers.parts.emergency') }}</dt><dd>@if ($driver->emergency_name){{ $driver->emergency_name }}@if ($driver->emergency_relation) ({{ $driver->emergency_relation }})@endif @if ($driver->emergency_mobile)<a href="tel:{{ $driver->emergency_mobile }}" class="btn-link">{{ Display::digits($local($driver->emergency_mobile)) }}</a>@endif @else — @endif</dd>
                    @if ($driver->note)<dt class="text-gray-600">{{ $f('note') }}</dt><dd>{{ $driver->note }}</dd>@endif
                </dl>
            </section>

            <section class="card" aria-labelledby="pictures-title">
                <h2 id="pictures-title" class="mb-2 font-semibold">{{ __('drivers.parts.pictures') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach (DriverPaper::OWN as $kind)
                        <li class="flex items-center justify-between gap-3 py-2"><span>{{ __('drivers.papers.'.$kind) }}</span>@include('drivers::drivers._paper', ['paper' => $own->get($kind), 'open' => $kyc || $kind === DriverPaper::PHOTO])</li>
                    @endforeach
                </ul>
                @if ($driver->agreed_on)<p class="help">{{ __('drivers.agreed', ['day' => Display::date($driver->agreed_on)]) }}@if ($driver->agreedBy) · {{ $driver->agreedBy->name }}@endif</p>@endif
            </section>

            @if ($driver->guarantors->isNotEmpty())
                <section class="card" aria-labelledby="guarantors-title">
                    <h2 id="guarantors-title" class="mb-2 font-semibold">{{ __('drivers.parts.guarantors') }}</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($driver->guarantors as $guarantor)
                            <li class="py-2">
                                <p><span class="font-medium">{{ $guarantor->party?->name }}</span>@if ($guarantor->relation) ({{ $guarantor->relation }})@endif @if ($guarantor->party?->mobile)<a href="tel:{{ $guarantor->party->mobile }}" class="btn-link">{{ Display::digits($local($guarantor->party->mobile)) }}</a>@endif</p>
                                <p class="text-gray-600">{{ $f('nid') }}: {{ $guarantor->nid_last4 ? Display::digits($revealed ? (string) $guarantor->nid : (string) $guarantor->maskedSensitive('nid')) : '—' }}</p>
                                <div class="flex items-center justify-between gap-3"><span class="text-gray-600">{{ $f('paper') }}</span>@include('drivers::drivers._paper', ['paper' => $guarantor->paper, 'open' => $kyc])</div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            @if ($owes !== null)
                <section class="card" aria-labelledby="owes-title"><h2 id="owes-title" class="text-sm text-gray-600">{{ __('drivers.'.($owes > 0 ? 'owes' : ($owes < 0 ? 'advance' : 'even'))) }}</h2>@if ($owes !== 0)<p @class(['text-2xl font-semibold', 'text-rose-700' => $owes > 0])>{{ Display::money(abs($owes) / 100) }}</p>@endif @if (Access::allows('transport.collection.deposit.view') && \App\Modules\Reports\Support\ModuleSwitch::on($driver->business, 'M38'))<a href="{{ route('panel.daily_deposits.driver', $driver) }}" class="btn-link !px-0 text-sm">{{ __('daily_deposits.driver_book') }}</a>@endif @include('driver_ledger::partials.link')</section>
            @endif
            @allowed('core.party.party.view')<p class="text-sm"><a href="{{ route('panel.parties.show', $driver->party) }}" class="btn-link !px-0">{{ __('drivers.party_page') }}</a></p>@endallowed

            @if ($kyc && $hasNumbers && ! $revealed)
                <section class="card" aria-labelledby="kyc-title">
                    <h2 id="kyc-title" class="font-semibold">{{ __('drivers.kyc.title') }}</h2>
                    <form method="POST" action="{{ route('panel.drivers.kyc', $driver) }}" class="mt-2 space-y-2" novalidate>
                        @csrf
                        <x-form.text name="kyc_reason" :label="__('drivers.kyc.why')" maxlength="200" required />
                        <button type="submit" class="btn-secondary">{{ __('drivers.kyc.show') }}</button>
                    </form>
                    <p class="help">{{ __('drivers.kyc.help') }}</p>
                </section>
            @endif

            @allowed('transport.vehicle.driver.manage')
                @if ($driver->isLeft())
                    <form method="POST" action="{{ route('panel.drivers.back', $driver) }}">@csrf<button type="submit" class="btn-secondary w-full justify-center">{{ __('drivers.leave.back') }}</button></form>
                @else
                    <details class="card" @if ($errors->hasAny(['day', 'reason'])) open @endif>
                        <summary class="cursor-pointer font-semibold">{{ __('drivers.leave.title') }}</summary>
                        <form method="POST" action="{{ route('panel.drivers.leave', $driver) }}" class="mt-3 space-y-3" novalidate>
                            @csrf
                            @if ($owes !== null && $owes > 0)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('drivers.leave.owes', ['amount' => Display::money($owes / 100)]) }}</p>@endif
                            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
                            <x-form.text name="reason" :label="$f('reason')" maxlength="200" required />
                            <p class="help">{{ __('drivers.leave.help') }}</p>
                            <button type="submit" class="btn-secondary">{{ __('drivers.leave.do') }}</button>
                        </form>
                    </details>
                @endif
            @endallowed
        </aside>
    </div>
</x-layouts.panel>
