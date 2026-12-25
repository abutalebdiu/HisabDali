{{-- M55.01 Who left, and whose papers are still here; nothing goes by itself. Needs $rows (TenantPapers::due), $days, $may. Added by hand (batch 33). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('rent_papers.old.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_papers.old.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('rent_papers.old.help', ['n' => Display::number($days)]) }}</p>
    @include('properties::partials.nav', ['at' => 'papers'])
    @error('yes')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('rent_papers.old.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($rows as $row)
            <li class="px-4 py-3"><a href="{{ route('panel.rent_tenants.show', $row->last) }}" class="font-medium text-emerald-800">{{ $row->party?->name }}</a><p class="text-sm text-gray-600">{{ $row->last->unit->fullLabel() }} · {{ __('rent_tenants.until', ['date' => Display::date($row->last->until_on)]) }}</p>
                <form method="POST" action="{{ route('panel.rent_tenants.papers.clear', $row->last) }}" class="mt-2 flex flex-wrap items-center gap-3">@csrf @method('DELETE')<input type="hidden" name="why" value="old"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="yes" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('rent_papers.yes') }}</label><button type="submit" class="btn-danger">{{ __('rent_papers.clear') }}</button></form></li>
        @endforeach</ul>@endif
    <form method="POST" action="{{ route('panel.rent_tenants.old_papers.days') }}" class="card mt-4 flex max-w-3xl flex-wrap items-end gap-3" novalidate>@csrf @method('PUT')<div class="min-w-0 flex-1"><x-form.number name="papers_days" :label="__('rent_papers.fields.papers_days')" :value="$days" :decimals="0" required /></div><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
