{{-- M45.03 Labour on the page of a project: wages, what is owed, the presses. Needs $project. Included by con_projects::show. Added by hand (batch 28). --}}
@php use App\Modules\ConLabour\Support\Wages; use App\Modules\ConLabour\Support\WorkerAdvances; use App\Modules\Ledger\Support\Money; $figures = Wages::figures($project) + WorkerAdvances::figures($project); @endphp
<section class="card" aria-labelledby="labour-title">
    <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="labour-title" class="font-semibold">{{ __('con_labour.title') }}</h2><a href="{{ route('panel.con_labour.index', ['project' => $project->getKey()]) }}" class="btn-link !px-0 text-sm">{{ __('con_labour.buttons.show') }}</a></div>
    <dl class="mt-2 grid grid-cols-2 gap-2 text-sm">
        <div><dt class="text-gray-600">{{ __('con_labour.wages') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($figures['wages']) }}</dd></div>
        <div><dt class="text-gray-600">{{ __('con_labour.owed') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($figures['owed']) }}</dd></div>
        @if ($figures['advance'] > 0)<div><dt class="text-gray-600">{{ __('con_labour.advance.site') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($figures['advance']) }}</dd></div>@endif
    </dl>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($project->isOpen())@allowed('service.contractor.labour.record')<a href="{{ route('panel.con_labour.sheet', ['project' => $project->getKey()]) }}" class="btn-primary">{{ __('con_labour.buttons.sheet') }}</a>@endallowed @endif
        @if ($figures['owed'] > 0)@allowed('service.contractor.labour.pay')<a href="{{ route('panel.con_labour.pay', ['project' => $project->getKey()]) }}" class="btn-secondary">{{ __('con_labour.buttons.pay') }}</a>@endallowed @endif
        <a href="{{ route('panel.con_labour.jobs', ['project' => $project->getKey()]) }}" class="btn-secondary">{{ __('con_labour.nav.jobs') }}</a>
    </div>
</section>
