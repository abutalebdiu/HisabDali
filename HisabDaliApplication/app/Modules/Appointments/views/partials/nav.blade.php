{{-- M42.02 The pages of appointments. Needs $at (day, screen, print, report); $day for the paper. Added by hand (batch 26). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['day' => route('panel.appointments.index'), 'screen' => route('panel.appointments.screen'), 'print' => route('panel.appointments.print', array_filter(['day' => $day ?? null])), 'report' => route('panel.appointments.report'),
        'services' => Access::allows('service.salon.service.view') && Route::has('panel.salon_services.index') ? route('panel.salon_services.index') : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('appointments.title') }}">
    @foreach ($links as $key => $url)
        <a href="{{ $url }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('appointments.nav.'.$key) }}</a>
    @endforeach
</nav>
