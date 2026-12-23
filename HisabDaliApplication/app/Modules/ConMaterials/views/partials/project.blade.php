{{-- M45.04 On the page of a project: what is on its site. Needs $project. Added by hand (batch 28). --}}
@php
    use App\Modules\ConMaterials\Support\SiteStock; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness;
    $there = array_values(array_filter(SiteStock::of(CurrentBusiness::get(), [$project])[(string) $project->getKey()], fn ($r) => $r['now'] > 0));
    $figures = SiteStock::seesValue() ? \App\Modules\ConMaterials\Support\Materials::figures($project) : null;
@endphp
<section class="card" aria-labelledby="materials-title">
    <h2 id="materials-title" class="font-semibold">{{ __('con_materials.partial.title') }}</h2>
    @if ($figures)
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">@foreach (['sent', 'used', 'on_site'] as $k)<div><dt class="text-gray-600">{{ __('con_materials.figures.'.$k) }}</dt><dd class="font-semibold tabular-nums">{{ Money::signed($figures[$k]) }}</dd></div>@endforeach</dl>
    @endif
    <p class="mt-2 text-sm text-gray-700">@if ($there === []){{ __('con_materials.sites.empty') }}@else{{ collect($there)->take(4)->map(fn ($r) => $r['item']->name.' '.StockQty::text($r['item'], \App\Modules\Stock\Support\Num::format($r['now'], 3), CurrentBusiness::get()))->implode(', ') }}@if (count($there) > 4) …@endif @endif</p>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($project->isOpen())@allowed('service.contractor.material.record')<a href="{{ route('panel.con_materials.create', ['kind' => 'send', 'project' => $project->getKey()]) }}" class="btn-secondary !px-3 !py-1.5">{{ __('con_materials.send') }}</a>@if ($there !== [])<a href="{{ route('panel.con_materials.site', $project) }}#use" class="btn-secondary !px-3 !py-1.5">{{ __('con_materials.use') }}</a>@endif @endallowed @endif
        <a href="{{ route('panel.con_materials.site', $project) }}" class="btn-link !px-0">{{ __('con_materials.partial.open') }}</a>
    </div>
</section>
