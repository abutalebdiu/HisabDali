{{-- M45.05 On the page of a project: billed, still due, held; and the two buttons used most. Needs $project. Added by hand (batch 28). --}}
@php use App\Modules\ConBills\Support\Bills; use App\Modules\Ledger\Support\Money; $sums = Bills::figures($project); @endphp
<section class="card" aria-labelledby="con-bills-title">
    <div class="mb-3 flex items-center justify-between gap-3"><h2 id="con-bills-title" class="font-semibold">{{ __('con_bills.title') }}</h2><a href="{{ route('panel.con_bills.project', $project) }}" class="btn-link !px-0 text-sm">{{ __('con_bills.show.all') }}</a></div>
    <dl class="grid grid-cols-3 gap-3 text-sm">
        @foreach (['received', 'due', 'retention'] as $key)<div><dt class="text-xs text-gray-600">{{ __('con_bills.figures.'.$key) }}</dt><dd @class(['font-semibold tabular-nums', 'text-amber-800' => $key === 'due' && $sums['due'] > 0])>{{ Money::show($sums[$key]) }}</dd></div>@endforeach
        @foreach (['advance_left', 'security'] as $key)@if ($sums[$key] > 0)<div><dt class="text-xs text-gray-600">{{ __('con_bills.figures.'.$key) }}</dt><dd class="tabular-nums">{{ Money::show($sums[$key]) }}</dd></div>@endif @endforeach
    </dl>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($project->isOpen())@allowed('service.contractor.bill.create')<a href="{{ route('panel.con_bills.create', ['project' => $project->getKey()]) }}" class="btn-secondary">+ {{ __('con_bills.new') }}</a>@endallowed @endif
        @allowed('service.contractor.money.receive')<a href="{{ route('panel.con_bills.money.create', ['project' => $project->getKey()]) }}" class="btn-secondary">{{ __('con_bills.take_money') }}</a>@endallowed
    </div>
</section>
