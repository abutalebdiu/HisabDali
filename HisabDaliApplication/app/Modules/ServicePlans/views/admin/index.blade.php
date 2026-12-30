{{-- M81.16 All yearly contracts, only to look at (/admin/service_contracts). Needs $rows, $tab, $words, $counts. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $t = fn (string $key) => __('service_contracts.admin.'.$key); @endphp
<x-layouts.admin :title="$t('title')">
    <a href="{{ route('admin.service_board.index') }}" class="btn-link !px-0 !text-indigo-700">← {{ __('service_board.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $t('title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.service_contracts.index', 'statuses' => __('service_contracts.panel.tabs'), 'status' => $tab, 'keep' => ['q' => $words]])
    <form method="GET" action="{{ route('admin.service_contracts.index') }}" class="mb-4 flex gap-2" role="search"><input type="hidden" name="status" value="{{ $tab }}"><input type="search" name="q" value="{{ $words }}" placeholder="{{ $t('search') }}" aria-label="{{ $t('search') }}" class="input max-w-sm"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('service_contracts.panel.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table"><tbody>
            @foreach ($rows as $c)
                <tr><td><a href="{{ route('admin.service_contracts.show', $c->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $c->number }}</a><span class="block text-xs text-gray-500">{{ $c->planName() }}</span></td><td>{{ $c->provider_name }}</td><td>{{ $c->ends_on ? __('service_contracts.list.until', ['date' => Display::date($c->ends_on)]) : '-' }}</td>
                    <td>@if ($c->ran()){{ __('service_contracts.list.done', ['done' => Display::number($c->visits->where('kind', 'visit')->where('state', 'done')->count()), 'all' => Display::number($c->visits->where('kind', 'visit')->count())]) }}@endif</td><td class="whitespace-nowrap text-right">{{ Money::show($c->price_paisa) }}</td><td>@include('service_plans::partials.state')</td></tr>
            @endforeach
        </tbody></table></div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
