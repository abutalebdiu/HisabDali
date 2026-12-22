{{--
    M34.04 "কাগজের মেয়াদ": papers that ended, end soon or have no end date,
    with counts, filters, CSV and print, and a renew button on each row.
    Added by hand (batch 11).
--}}
@php
    use App\Support\Display;
    use App\Modules\Documents\Support\DocumentOwners;
    use App\Modules\Documents\Support\ExpiryList;

    $on = array_filter($filters, fn ($v) => $v !== '');
    $keep = fn (array $change) => route('panel.documents.expiry', array_filter(array_replace($filters, $change), fn ($v) => $v !== ''));
    $stateLabel = fn (string $state) => match (true) {
        $state === '' => __('documents.expiry.states.start'),
        ctype_digit($state) => __('documents.expiry.states.within', ['days' => Display::number($state)]),
        default => __('documents.expiry.states.'.$state),
    };
    $canRenew = \App\Support\Access\Access::allows('core.document.document.create');
    $canEdit = \App\Support\Access\Access::allows('core.document.document.update');
@endphp

<x-layouts.panel :title="__('documents.expiry.title')">
    <a href="{{ route('panel.documents.index') }}" class="btn-link !px-0">← {{ __('documents.title') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('documents.expiry.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            @allowed('core.report.report.export')
                <a href="{{ route('panel.documents.expiry_print', $on) }}" class="btn-secondary !py-1.5 text-sm">{{ __('documents.expiry.print') }}</a>
                <a href="{{ route('panel.documents.expiry_export', $on) }}" class="btn-secondary !py-1.5 text-sm">@include('site.partials.icon', ['name' => 'download', 'class' => 'h-4 w-4']) {{ __('documents.expiry.csv') }}</a>
            @endallowed
            @allowed('core.business.settings.update')
                <a href="{{ route('panel.documents.expiry_settings') }}" class="btn-secondary !py-1.5 text-sm">@include('site.partials.icon', ['name' => 'bell', 'class' => 'h-4 w-4']) {{ __('documents.expiry.settings.title') }}</a>
            @endallowed
        </div>
    </div>
    <p class="text-sm text-gray-600 mt-1 mb-4 max-w-2xl">{{ __('documents.expiry.intro') }}</p>

    @unless ($choices['enabled'])
        <p class="mb-4 rounded-xl bg-amber-50 text-amber-800 text-sm p-3">{{ __('documents.expiry.reminders_off') }}</p>
    @endunless

    <nav aria-label="{{ __('documents.fields.expires_on') }}" class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-2">
        @foreach ($counts as $state => $count)
            @php $state = (string) $state; @endphp
            <a href="{{ $keep(['state' => $state]) }}" @if ($filters['state'] === $state) aria-current="page" @endif
               @class(['shrink-0 rounded-full px-3 py-1.5 text-sm border', 'bg-emerald-600 text-white border-emerald-600' => $filters['state'] === $state, 'bg-white border-gray-200 text-gray-700' => $filters['state'] !== $state])>{{ $stateLabel($state) }}
                <span @class(['font-semibold', 'text-rose-600' => $state === ExpiryList::ENDED && $count > 0 && $filters['state'] !== $state])>{{ Display::number((string) $count) }}</span></a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('panel.documents.expiry') }}" class="grid grid-cols-2 sm:flex gap-2 mb-4" role="search">
        @if ($filters['state'] !== '')<input type="hidden" name="state" value="{{ $filters['state'] }}">@endif
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('documents.search_placeholder') }}" class="input col-span-2 sm:flex-1" aria-label="{{ __('ui.search') }}">
        <select name="kind" class="input sm:w-48" aria-label="{{ __('documents.fields.kind') }}" onchange="this.form.submit()">
            <option value="">{{ __('documents.expiry.all_kinds') }}</option>
            @foreach ($kinds as $key => $label)
                <option value="{{ $key }}" @selected($filters['kind'] === (string) $key)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="owner_type" class="input sm:w-40" aria-label="{{ __('documents.fields.owner') }}" onchange="this.form.submit()">
            <option value="">{{ __('documents.all_owners') }}</option>
            @foreach ($ownerTypes as $type)
                <option value="{{ $type }}" @selected($filters['owner_type'] === $type)>{{ __('documents.owner_types.'.$type) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary shrink-0 !px-3 hidden sm:inline-flex" aria-label="{{ __('ui.search') }}">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4'])</button>
    </form>

    @if ($documents->isEmpty())
        <div class="card text-center py-10 text-gray-600">
            <p>{{ $on === [] ? __('documents.expiry.none_start') : __('documents.expiry.none') }}</p>
            @if ($on !== [])<a href="{{ route('panel.documents.expiry') }}" class="btn-link mt-2 inline-block">{{ __('ui.clear') }}</a>@endif
        </div>
    @else
        <ul class="card !p-0 divide-y divide-gray-100">
            @foreach ($documents as $document)
                @php
                    $owner = $owners[$document->documentable_type.':'.$document->documentable_id] ?? null;
                    $licence = in_array((string) $document->getKey(), $licences, true);
                @endphp
                <li class="p-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <a href="{{ route('panel.documents.show', $document) }}" class="min-w-0 flex-1 basis-60">
                        <span class="block font-medium text-gray-900 truncate">{{ $document->displayTitle() }}</span>
                        <span class="block text-xs text-gray-500 truncate">{{ $document::kindLabel((string) $document->kind) }}@if ($document->number) · {{ Display::digits((string) $document->number) }}@endif · {{ DocumentOwners::label($owner) }}</span>
                    </a>
                    <span class="text-sm">
                        @if ($document->expires_on)
                            <span class="block font-medium whitespace-nowrap">{{ Display::date($document->expires_on) }}</span>
                            @include('documents::partials.end_date', ['document' => $document])
                        @else
                            <span class="text-gray-500">{{ __('documents.expiry.no_date') }}</span>
                        @endif
                    </span>
                    <span class="shrink-0">
                        @if (! $document->expires_on)
                            @if ($canEdit)<a href="{{ route('panel.documents.edit', $document) }}" class="btn-secondary !py-1.5 text-sm">{{ __('documents.expiry.add_date') }}</a>@endif
                        @elseif ($licence)
                            @allowed('commerce.seller.licence.view')
                                <a href="{{ route('panel.seller_licences.index') }}" class="btn-secondary !py-1.5 text-sm">{{ __('documents.expiry.licence_open') }}</a>
                            @endallowed
                        @elseif ($canRenew)
                            <a href="{{ route('panel.documents.renew', $document) }}" class="btn-secondary !py-1.5 text-sm">{{ __('documents.expiry.renew') }}</a>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $documents->links() }}</div>
    @endif
</x-layouts.panel>
