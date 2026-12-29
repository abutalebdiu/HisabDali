{{-- M72.03 The pages of money given ahead beside each other. Needs $at (index, give, sardars, report). Added by hand (batch 42). --}}
@php
    $may = \App\Support\Access\Access::allows('commerce.brick.dadon.manage');
    $tabs = array_filter(['index' => 'brick_dadons.index', 'give' => $may ? 'brick_dadons.give' : null, 'sardars' => 'brick_sardars.index', 'report' => 'brick_dadons.report']);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('brick_dadons.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('brick_dadons.nav.'.$key) }}</a>@endforeach
</nav>
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
