{{-- M79.03 My own leave (/panel/my_leave), for an employee with a login. Needs $me, $kinds, $year, $balances, $settings, $leaves. Added by hand (batch 19). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('hr_leave.mine.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_leave.mine.title') }}</h1>
    <p class="mb-4 mt-1 text-sm text-gray-600">{{ $me->displayName() }} · {{ Display::digits($me->number) }}@if ($me->post) · {{ $me->post->name }}@endif</p>
    @error('leave')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror

    <section class="mb-4" aria-labelledby="my-left"><h2 id="my-left" class="mb-2 font-semibold">{{ __('hr_leave.mine.left', ['year' => Display::number($year)]) }}</h2>
        @if ($kinds->isEmpty())<p class="card text-gray-600">{{ __('hr_leave.balance.no_kind') }}</p>@else<div class="card overflow-x-auto p-0">@include('hr_leave::partials.balances')</div>@endif
    </section>

    @if ($settings['self_request'] && ! $me->isLeft() && $kinds->isNotEmpty())
        <section class="card mb-4 max-w-3xl" aria-labelledby="ask-title"><h2 id="ask-title" class="mb-3 font-semibold">{{ __('hr_leave.mine.ask') }}</h2>
            <form method="POST" action="{{ route('panel.my_leave.store') }}" enctype="multipart/form-data" novalidate>@csrf
                <div class="grid gap-4 sm:grid-cols-2">@include('hr_leave::partials.form')</div>
                <button type="submit" class="btn-primary mt-6">{{ __('hr_leave.mine.send') }}</button>
            </form></section>
    @elseif (! $settings['self_request'])<p class="card mb-4 max-w-3xl text-sm text-gray-600">{{ __('hr_leave.mine.off') }}</p>@endif

    <section aria-labelledby="list-title"><h2 id="list-title" class="mb-2 font-semibold">{{ __('hr_leave.mine.list') }}</h2>
        @if ($leaves->isEmpty())<p class="card text-gray-600">{{ __('hr_leave.mine.none') }}</p>
        @else
            <div class="card overflow-x-auto p-0"><table class="table">
                <thead><tr><th>{{ __('hr_leave.fields.kind_id') }}</th><th>{{ __('hr_leave.fields.days') }}</th><th>{{ __('hr_leave.fields.reason') }}</th><th>{{ __('hr_leave.fields.state') }}</th><th></th></tr></thead>
                <tbody>@foreach ($leaves as $leave)
                    <tr><td>{{ $leave->kind->name }}<span class="block text-xs text-gray-500">{{ Display::digits($leave->number) }}</span></td><td>@include('hr_leave::partials.dates')</td>
                        <td class="max-w-xs whitespace-pre-line text-sm">{{ $leave->reason ?: '—' }}@if ($leave->paper_path) <a href="{{ route('panel.my_leave.paper', $leave) }}" target="_blank" rel="noopener" class="btn-link !px-0">{{ __('hr_leave.show.paper') }}</a>@endif</td>
                        <td>@include('hr_leave::partials.state')@if ($leave->cancel_reason ?? $leave->decision_note)<span class="block text-xs text-gray-600">{{ $leave->cancel_reason ?? $leave->decision_note }}</span>@endif</td>
                        <td class="text-right">@if ($leave->isAsked())<form method="POST" action="{{ route('panel.my_leave.withdraw', $leave) }}">@csrf<button type="submit" class="btn-link">{{ __('hr_leave.mine.withdraw') }}</button></form>@endif</td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="mt-4">{{ $leaves->links() }}</div>
        @endif
        <p class="help">{{ __('hr_leave.mine.wrong') }}</p>
    </section>
</x-layouts.panel>
