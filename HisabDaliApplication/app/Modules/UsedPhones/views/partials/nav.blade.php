{{-- M63.04 The pages of used phones beside each other. Needs $at (list, report, settings). Added by hand (batch 38). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['list' => ['index', true], 'report' => ['report', Access::allows('commerce.phone_shop.used.view')], 'settings' => ['settings', Access::allows('commerce.phone_shop.used.manage')]];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('used_phones.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if ($may)<a href="{{ route('panel.used_phones.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('used_phones.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
