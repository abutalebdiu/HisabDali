{{-- M26.05 The findings, the worst first. Needs $findings, $show, $severity, $area. Added by hand (batch 18). --}}
@php use App\Support\Display; $any = ['' => __('launch_review.findings.any')]; @endphp
<x-layouts.admin :title="__('launch_review.findings.title')">
    @include('launch_review::admin._nav', ['active' => 'findings'])
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">{{ __('launch_review.findings.title') }}</h1>
        @allowed('admin.launch_review.update')<a href="{{ route('admin.launch_review.findings.create') }}" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('launch_review.findings.new') }}</a>@endallowed
    </div>
    <form method="GET" class="card mb-4 grid gap-3 sm:grid-cols-4 sm:items-end">
        <x-form.select name="show" :label="__('launch_review.fields.state')" :value="$show" :options="['open' => __('launch_review.findings.open'), 'fixed' => __('launch_review.findings.fixed'), 'accepted' => __('launch_review.findings.accepted'), 'all' => __('launch_review.findings.all')]" />
        <x-form.select name="severity" :label="__('launch_review.fields.severity')" :value="$severity" :options="$any + (array) __('launch_review.severity')" />
        <x-form.select name="area" :label="__('launch_review.fields.area')" :value="$area" :options="$any + (array) __('launch_review.areas')" />
        <button type="submit" class="btn-secondary h-fit">{{ __('ui.search') }}</button>
    </form>
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>{{ __('launch_review.fields.severity') }}</th><th>{{ __('launch_review.fields.title') }}</th><th>{{ __('launch_review.fields.owner_id') }}</th><th>{{ __('launch_review.fields.due_on') }}</th></tr></thead>
            <tbody>
                @forelse ($findings as $f)
                    <tr>
                        <td>@include('launch_review::admin._severity', ['severity' => $f->severity])</td>
                        <td class="min-w-64"><a href="{{ route('admin.launch_review.findings.show', $f) }}" class="font-medium text-indigo-700 hover:underline">{{ $f->heading() }}</a><span class="block text-xs text-gray-500">{{ $f->number }}, {{ __('launch_review.areas.'.$f->area) }}, {{ __('launch_review.finding_state.'.$f->state) }}</span></td>
                        <td>{{ $f->owner?->name ?? __('launch_review.findings.nobody') }}</td>
                        <td class="whitespace-nowrap">{{ Display::date($f->due_on) }}@if ($f->isLate())<span class="block text-xs text-red-800">{{ __('launch_review.findings.late') }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-600">{{ __('launch_review.findings.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $findings->links() }}</div>
</x-layouts.admin>
