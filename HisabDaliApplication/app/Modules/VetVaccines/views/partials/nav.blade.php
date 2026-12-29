{{-- M78.03 The tabs of the vaccine pages. $at: days, kinds, goods or sms. Added by hand (batch 45). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['days' => ['panel.vet_vaccines.index', 'health.vet.vaccine.view'], 'kinds' => ['panel.vet_vaccine_kinds.index', 'health.vet.vaccine.view'], 'goods' => ['panel.feed_goods.index', 'core.inventory.item.view'], 'sms' => ['panel.vet_sms.settings', 'health.vet.message.send']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('vet_vaccines.title') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('vet_vaccines.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
