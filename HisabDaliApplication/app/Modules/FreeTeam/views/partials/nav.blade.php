{{-- M47.04 The pages of the team. Needs $at (index, pay, payments, report). Added by hand (batch 29). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['index' => 'panel.free_team.index', 'pay' => Access::allows('service.freelance.team.pay') ? 'panel.free_team.pay' : null, 'payments' => 'panel.free_team.payments', 'report' => 'panel.free_team.report']);
@endphp
@allowed('service.freelance.team.view')
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('free_team.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('free_team.nav.'.$key) }}</a>@endforeach
</nav>
@endallowed
@error('form')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
