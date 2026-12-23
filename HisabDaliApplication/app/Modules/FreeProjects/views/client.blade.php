{{-- M47.01 One client: projects, dues (M47.02), renewals (M47.05). Needs $party, $client, $projects, $dues (or null), $today, $seesPrice. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Support\Access\Access; use App\Support\Display; $contact = Access::allowsAny(['service.freelance.project.manage', 'service.freelance.invoice.view']); $f = fn (string $k) => __('free_projects.clients.fields.'.$k); @endphp
<x-layouts.panel :title="$party->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_clients.index') }}" class="btn-link !px-0">← {{ __('free_projects.clients.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1><p class="text-gray-700">{{ collect([$client->country, $client->currency])->filter()->implode(' · ') }}</p></div>
        <div class="flex flex-wrap gap-2">@allowed('service.freelance.project.manage')<a href="{{ route('panel.free_projects.create', ['client' => $party->getKey()]) }}" class="btn-primary">+ {{ __('free_projects.new') }}</a><a href="{{ route('panel.free_clients.edit', $party) }}" class="btn-secondary">{{ __('free_projects.clients.edit') }}</a>@endallowed
            @allowed('core.party.party.view')<a href="{{ route('panel.parties.show', $party) }}" class="btn-secondary">{{ __('free_projects.clients.account') }}</a>@endallowed</div>
    </div>
    @if (! empty($dues))<section class="card mb-4 text-sm"><h2 class="text-gray-600">{{ __('free_projects.show.due') }}</h2><p class="text-lg font-semibold tabular-nums">@foreach ($dues as $currency => $minor)<span class="mr-4">{{ Fx::showFull($minor, $currency) }}</span>@endforeach</p></section>@endif
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('free_projects.clients.projects') }}</h2>
            @if ($projects->isEmpty())<p class="text-sm text-gray-600">{{ __('free_projects.clients.no_projects') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($projects as $project)<li><a href="{{ route('panel.free_projects.show', $project) }}" class="flex items-start justify-between gap-3 py-2 text-sm hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium text-emerald-800">{{ $project->name }}</span><span class="block text-xs text-gray-600">{{ Display::digits($project->number()) }}</span></span><span class="shrink-0 text-right">@include('free_projects::partials.state')@if ($seesPrice)<span class="block tabular-nums">{{ $project->priceText() }}</span>@endif</span></a></li>@endforeach</ul>@endif
        </section>
        @if ($contact)<section class="card"><h2 class="mb-2 font-semibold">{{ __('free_projects.show.details') }}</h2><dl class="space-y-2 text-sm">
            @if ($party->mobile)@allowed('core.party.party.view')<div><dd><a href="tel:{{ $party->mobile }}" class="underline">{{ __('free_projects.clients.call') }}</a></dd></div>@endallowed @endif
            @foreach (['email', 'phone', 'bill_address', 'tax_no'] as $key)@if (filled($client->{$key}))<div class="flex gap-2"><dt class="shrink-0 text-gray-600">{{ $f($key) }}:</dt><dd class="min-w-0 break-words">{{ $client->{$key} }}</dd></div>@endif @endforeach
            <div><dd>{{ __('free_projects.clients.papers_in', ['lang' => __('free_projects.clients.langs.'.$client->paperLang())]) }}</dd></div>
            @if ($client->notes)<div><dd class="whitespace-pre-line text-gray-700">{{ $client->notes }}</dd></div>@endif</dl></section>@endif
        @if (Access::allows('service.freelance.invoice.view'))@includeIf('free_invoices::partials.client', ['party' => $party])@endif
        @if (Access::allows('service.freelance.renewal.view'))@includeIf('free_renewals::partials.client', ['party' => $party])@endif
    </div>
</x-layouts.panel>
