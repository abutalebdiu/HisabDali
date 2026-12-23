{{-- M45.03 The pages of labour. Needs $at (index, pay, workers, jobs, payments, report). Added by hand (batch 28). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['index' => 'panel.con_labour.index', 'pay' => Access::allows('service.contractor.labour.pay') ? 'panel.con_labour.pay' : null, 'workers' => 'panel.con_labour.workers', 'jobs' => 'panel.con_labour.jobs', 'payments' => 'panel.con_labour.payments', 'report' => 'panel.con_labour.report']);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('con_labour.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('con_labour.nav.'.$key) }}</a>@endforeach
</nav>
@error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
