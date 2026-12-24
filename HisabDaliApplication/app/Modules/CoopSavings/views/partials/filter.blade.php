{{-- M49.02 Groups and search of a list. Needs $route, $groups, $group, $words; on wish $day, $today (ids of the groups that meet that day). Added by hand (batch 30). --}}
@php $keep = array_filter(['day' => $day ?? null, 'q' => $words]); @endphp
<form method="GET" action="{{ route($route) }}" class="mb-3 flex flex-wrap items-end gap-2" role="search">
    @if ($group)<input type="hidden" name="group" value="{{ $group }}">@endif
    @isset($day)<div><label for="f_day" class="label">{{ __('coop_savings.fields.day') }}</label><input type="date" id="f_day" name="day" value="{{ $day }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input"></div>@endisset
    <div class="min-w-0 flex-1 sm:max-w-xs"><label for="f_q" class="label">{{ __('coop_savings.search') }}</label><input type="search" id="f_q" name="q" value="{{ $words }}" class="input"></div>
    <button type="submit" class="btn-secondary">{{ __('coop_savings.buttons.show') }}</button>
</form>
@if ($groups !== [])
    <p class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm">@foreach (['' => __('coop_savings.all_groups')] + $groups + ['none' => __('coop_savings.no_group')] as $key => $name)<a href="{{ route($route, array_filter(['group' => $key]) + $keep) }}" @class(['shrink-0 rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $group === (string) $key, 'border-amber-400' => (string) $group !== (string) $key && in_array($key, $today ?? [], true), 'border-gray-200' => (string) $group !== (string) $key && ! in_array($key, $today ?? [], true)])>{{ $name }}</a>@endforeach</p>
@endif
