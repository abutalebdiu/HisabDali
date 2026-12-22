{{-- M79.02 The number for a screen at the shop (/panel/hr_attendance/code); the page opens itself again when it changes. Needs $business, $code, $seconds, $settings. Added by hand (batch 18). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta http-equiv="refresh" content="{{ $seconds + 1 }}">
    @include('hr::attendance._paper', ['title' => __('hr_attendance.code.title').' · '.$business->name, 'landscape' => false])
</head>
<body class="min-h-screen bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto grid min-h-screen max-w-3xl place-items-center p-6 text-center">
        <div>
            <p class="text-lg font-semibold">{{ $business->name }}</p>
            @if ($settings['self_check'] && $settings['self_code'])
                <p class="mt-2 text-gray-600">{{ __('hr_attendance.code.say') }}</p>
                <p class="my-6 text-8xl font-bold tracking-[0.2em]" aria-live="polite">{{ Display::digits($code) }}</p>
                <p class="text-sm text-gray-600">{{ __('hr_attendance.code.changes') }}</p>
            @else
                <p class="my-6 text-gray-700">{{ __('hr_attendance.code.off') }}</p>
            @endif
            <p class="mt-6 text-sm text-gray-500">{{ __('hr_attendance.code.honest') }}</p>
            <a href="{{ route('panel.hr_attendance.index') }}" class="btn-link mt-4 inline-block">← {{ __('hr_attendance.title') }}</a>
        </div>
    </main>
</body>
</html>
