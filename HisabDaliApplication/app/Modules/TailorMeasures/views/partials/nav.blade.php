{{-- M62.02, M62.03 The pages of the tailor beside each other. Needs $at (orders, work, deliveries, measures, garments, report, wages, mine, sms, settings). Added by hand (batch 37). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['orders' => ['tailor_orders.index', 'order.view'], 'work' => ['tailor_work.index', 'work.manage'], 'deliveries' => ['tailor_deliveries.index', 'order.view'], 'measures' => ['tailor_measures.index', 'measure.view'], 'garments' => ['tailor_garments.index', 'order.view'], 'report' => ['tailor_orders.report', 'order.view'], 'wages' => ['tailor_wages.index', 'wage.view'], 'mine' => ['tailor_wages.mine', 'work.manage'], 'sms' => ['tailor_sms.index', 'order.view'], 'settings' => ['tailor_settings.index', 'order.manage']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('tailor_measures.nav.label') }}">
    @foreach ($tabs as $key => [$route, $right])
        @if (Access::allows('commerce.tailoring.'.$right) && ($key !== 'mine' || \App\Modules\TailorWages\Support\WagePeople::behind(\App\Support\Access\CurrentBusiness::membership()) !== null))<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('tailor_measures.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
