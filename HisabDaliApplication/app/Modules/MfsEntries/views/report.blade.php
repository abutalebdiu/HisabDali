{{-- M65.02 How many and how much, by day, company or kind (/panel/mfs_entries/report). Needs what MfsEntryController::report gives. Added by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_entries.report.title')">
    @include('mfs_floats::partials.nav', ['at' => 'entries'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('mfs_entries.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (\App\Modules\MfsEntries\Support\EntryReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('mfs_entries.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="text-sm text-gray-600">{{ __('mfs_entries.report.not_income') }}</p>
</x-layouts.panel>
