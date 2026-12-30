{{-- M81.16 One office as an admin sees it: its paper, and pausing it. What it spends is not here. Needs $office (contact, places), $own, $people and $bookings (counts). Added by hand (batch 48). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceOffices\Support\OfficePapers; use App\Support\Access\Access; use App\Support\Display;
    $t = fn (string $key) => __('service_offices.admin.'.$key); $f = fn (string $key) => __('service_offices.fields.'.$key); $may = Access::allows('admin.service_office.update');
@endphp
<x-layouts.admin :title="$office->name">
    <a href="{{ route('admin.service_offices.index') }}" class="btn-link !px-0 !text-indigo-700">← {{ $t('title') }}</a>
    <h1 class="mb-4 mt-2 flex flex-wrap items-center gap-3 text-xl font-semibold">{{ $office->name }} @if ($office->isChecked())@include('service_offices::partials.mark')@endif <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">{{ __('service_offices.states.'.$office->state) }}</span></h1>
    @if ($own)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('own') }}</p>@endif
    <div class="max-w-3xl space-y-4">
        <section class="card">
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
                <dt class="text-gray-500">{{ $f('kind') }}</dt><dd>{{ __('service_offices.kinds.'.$office->kind) }}</dd>
                <dt class="text-gray-500">{{ $f('contact_user_id') }}</dt><dd>{{ $office->contact?->name ?? '-' }}</dd>
                <dt class="text-gray-500">{{ $t('columns.places') }}</dt><dd>{{ $office->places->map(fn ($p) => $p->label.' ('.$p->areaLabel().')')->join(', ') ?: '-' }}</dd>
                <dt class="text-gray-500">{{ $t('columns.people') }}</dt><dd>{{ Display::number($people) }}</dd>
                <dt class="text-gray-500">{{ $t('bookings') }}</dt><dd>{{ Display::number($bookings) }}</dd>
                <dt class="text-gray-500">{{ $t('created') }}</dt><dd>{{ W::time($office->created_at) }}</dd>
                @if ($office->state_why)<dt class="text-gray-500">{{ $f('why') }}</dt><dd>{{ $office->state_why }}</dd>@endif
            </dl>
        </section>
        <section class="card" id="paper">
            <h2 class="font-semibold">{{ $t('paper') }}</h2>
            <p class="mt-1 text-sm">{{ __('service_offices.papers.'.$office->paper_state) }}@if ($office->paper_decided_at) · {{ $t('decided') }} {{ W::time($office->paper_decided_at) }}@endif @if ($office->paper_reason) · {{ __('service_offices.reasons.'.$office->paper_reason) }} {{ $office->paper_note }}@endif</p>
            @if ($may && $office->registration_no)<p class="mt-1 text-sm">{{ $f('registration_no') }}: <span class="font-mono">{{ $office->registration_no }}</span></p>@endif
            @if ($may && $office->paper_path)<p class="mt-2 text-sm"><a href="{{ route('admin.service_offices.paper', $office) }}" target="_blank" rel="noopener noreferrer" class="text-indigo-700 hover:underline">{{ $t('open_paper') }}</a> <span class="text-xs text-gray-500">{{ $t('look_note') }}</span></p>@endif
            @if ($may && ! $own && $office->paper_state === 'waiting')
                <form method="POST" action="{{ route('admin.service_offices.decide', $office) }}" class="mt-3">@csrf<input type="hidden" name="decision" value="pass"><input type="hidden" name="seen" value="{{ OfficePapers::seen($office) }}"><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $t('pass') }}</button></form>
                <form method="POST" action="{{ route('admin.service_offices.decide', $office) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="decision" value="refuse"><input type="hidden" name="seen" value="{{ OfficePapers::seen($office) }}">
                    <x-form.select name="reason" :label="$f('reason')" required :options="collect(OfficePapers::REASONS)->mapWithKeys(fn ($r) => [$r => __('service_offices.reasons.'.$r)])->all()" />
                    <x-form.text name="note" :label="$f('note')" maxlength="250" />
                    <button type="submit" class="btn-danger sm:w-fit">{{ $t('refuse') }}</button></form>
            @endif
        </section>
        @if ($may && $office->state === 'active')
            <form method="POST" action="{{ route('admin.service_offices.pause', $office) }}" class="card space-y-3" novalidate>@csrf<h2 class="font-semibold">{{ $t('pause') }}</h2><p class="text-sm text-gray-600">{{ $t('pause_help') }}</p><x-form.text name="why" :label="$f('why')" required maxlength="250" /><button type="submit" class="btn-danger">{{ $t('pause') }}</button></form>
        @elseif ($may && $office->state === 'paused')
            <form method="POST" action="{{ route('admin.service_offices.resume', $office) }}" class="card">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $t('resume') }}</button></form>
        @endif
    </div>
</x-layouts.admin>
