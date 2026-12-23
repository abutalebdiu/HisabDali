{{-- M45.05 First: for which project. Needs $options, $to (route), $keep, $title. Added by hand (batch 28). --}}
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.index') }}" class="btn-link !px-0">← {{ __('con_bills.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($options === [])<p class="card text-gray-600">{{ __('con_bills.pick.none') }} @if (Route::has('panel.con_projects.index'))@allowed('service.contractor.project.view')<a href="{{ route('panel.con_projects.index') }}" class="underline">{{ __('con_bills.pick.to_projects') }}</a>@endallowed @endif</p>
    @else
        <p class="mb-2 text-sm text-gray-600">{{ __('con_bills.pick.help') }}</p>
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($options as $id => $name)<li><a href="{{ route($to, ['project' => $id] + $keep) }}" class="block px-4 py-3 hover:bg-gray-50">{{ $name }}</a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
