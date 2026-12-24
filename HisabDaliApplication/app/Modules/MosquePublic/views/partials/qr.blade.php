{{-- M48.06 Whether strangers can see the accounts now, and where to change it. Needs $code, $open, $module. Added by hand (batch 30). --}}
@php use App\Support\Access\Access; $q = fn (string $key) => __('mosque_public.page.'.$key); @endphp
<section @class(['mb-4 rounded-lg px-4 py-3 text-sm', 'bg-emerald-50 text-emerald-900' => $open, 'bg-amber-50 text-amber-900' => ! $open])>
    <h2 class="font-semibold">{{ $q('title') }}</h2>
    <p class="mt-1">{{ $q(match (true) { $open => 'on', ! $module => 'no_module', $code === null => 'no_code', default => 'off' }) }}</p>
    <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
        @if ($open)<a href="{{ route('qr.accounts', $code->token) }}" target="_blank" rel="noopener" class="underline">{{ $q('see') }}</a>@endif
        @if ($module && $code !== null && Access::allows('core.qr.code.view'))<a href="{{ route('panel.qr_codes.show', $code) }}" class="underline">{{ $q('to_code') }}</a>
        @elseif ($module && $code === null && Access::allows('core.qr.code.create'))<a href="{{ route('panel.qr_codes.create') }}" class="underline">{{ $q('make_code') }}</a>@endif
    </p>
</section>
