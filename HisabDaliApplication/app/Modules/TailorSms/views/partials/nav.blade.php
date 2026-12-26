{{-- M62.03 The list and the settings. Needs $at (index, settings). Added by hand (batch 37). --}}
@if (\App\Support\Access\Access::allows('commerce.tailoring.sms.manage'))
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('tailor_sms.title') }}">
        @foreach (['index', 'settings'] as $key)<a href="{{ route('panel.tailor_sms.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-600 text-white' => $key === $at, 'border-gray-300 bg-white text-gray-800' => $key !== $at])>{{ __('tailor_sms.nav.'.$key) }}</a>@endforeach
    </nav>
@endif
