{{-- M47.02 First: for which project or client. Needs $projects, $clients. Added by hand (batch 29). --}}
<x-layouts.panel :title="__('free_invoices.pick.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_invoices.index') }}" class="btn-link !px-0">← {{ __('free_invoices.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('free_invoices.pick.title') }}</h1>
    @if ($projects === [] && $clients === [])
        <p class="card text-gray-600">{{ __('free_invoices.pick.none') }} @allowed('service.freelance.project.view')<a href="{{ route('panel.free_clients.index') }}" class="underline">{{ __('free_invoices.pick.to_clients') }}</a> · <a href="{{ route('panel.free_projects.index') }}" class="underline">{{ __('free_invoices.pick.to_projects') }}</a>@endallowed</p>
    @endif
    @foreach (['project' => $projects, 'client' => $clients] as $as => $options)
        @if ($options !== [])<h2 class="mb-2 mt-4 font-semibold">{{ __('free_invoices.pick.'.$as) }}</h2>
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($options as $id => $name)<li><a href="{{ route('panel.free_invoices.create', [$as => $id]) }}" class="block px-4 py-3 hover:bg-gray-50">{{ $name }}</a></li>@endforeach</ul>@endif
    @endforeach
</x-layouts.panel>
