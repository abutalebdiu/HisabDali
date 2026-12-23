{{-- M45.05 Running bills (/panel/con_bills?project=…&state=…). Needs what ConBillController::index() gives. Added by hand (batch 28). --}}
@php use App\Modules\ConBills\Support\BillList; use App\Modules\Ledger\Support\Money; $keep = $project ? ['project' => $project->getKey()] : []; @endphp
<x-layouts.panel :title="__('con_bills.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_bills.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_bills.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            @allowed('service.contractor.money.receive')<a href="{{ route('panel.con_bills.money.create', $keep) }}" class="btn-secondary">{{ __('con_bills.take_money') }}</a>@endallowed
            @allowed('service.contractor.bill.create')<a href="{{ route('panel.con_bills.create', $keep) }}" class="btn-primary">+ {{ __('con_bills.new') }}</a>@endallowed
        </div>
    </div>
    @include('con_bills::partials.nav', ['at' => 'bills'])
    @unless ($project)
        <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            @foreach ($sums as $key => $sum)<div><dt class="text-gray-600">{{ __('con_bills.figures.'.$key) }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-amber-800' => $key === 'due' && $sum > 0])>{{ Money::show($sum) }}</dd></div>@endforeach
        </dl>
    @endunless
    <form method="GET" action="{{ route('panel.con_bills.index') }}" class="mb-3 flex flex-wrap items-end gap-2">
        @if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
        <select name="project" class="input min-w-0 flex-1 sm:max-w-md" aria-label="{{ __('con_bills.project') }}"><option value="">{{ __('con_bills.all_projects') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected($project?->getKey() === $id)>{{ $name }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('reports.show') }}</button>
    </form>
    <div class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm" role="group">
        @foreach (['', ...BillList::SHOW] as $one)<a href="{{ route('panel.con_bills.index', $keep + array_filter(['state' => $one])) }}" @if ((string) $state === $one) aria-current="true" @endif @class(['shrink-0 rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $state === $one, 'border-gray-200 bg-white text-gray-700' => (string) $state !== $one])>{{ __('con_bills.show.'.($one ?: 'all')) }}</a>@endforeach
    </div>
    @if ($project)<p class="mb-3 text-sm"><a href="{{ route('panel.con_bills.project', $project) }}" class="underline">{{ __('con_bills.project_page') }}</a></p>@endif
    @if ($bills->isEmpty())<p class="card text-gray-600">{{ __($state || $project ? 'con_bills.none_here' : 'con_bills.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">@foreach ($bills as $bill)@include('con_bills::partials.bill_row', ['withProject' => true])@endforeach</ul>
        <div class="mt-3">{{ $bills->links() }}</div>
    @endif
</x-layouts.panel>
