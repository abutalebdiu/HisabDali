{{-- M54.01 Somebody leaves: what he gets or owes and which days are open first, then the last day. Needs $messMember, $sum, $accounts, $open, $runs, $today. Added by hand (batch 33). --}}
@php use App\Modules\MessPeople\Support\Handover; $w = fn (string $k, array $v = []) => __('mess_people.leave.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title', ['name' => $messMember->name()])">
    <h1 class="mb-4 text-xl font-semibold">{{ $w('title', ['name' => $messMember->name()]) }}</h1>
    <section class="card mb-4 max-w-2xl space-y-3">
        @if ($accounts)<div><h2 class="font-semibold">{{ $w('sum') }}</h2><p class="mt-1 text-lg">@include('mess_people::partials.sum', ['sum' => $sum])</p><p class="help">{{ $w('sum_help') }}</p></div>@endif
        <p class="text-sm">@if ($open === []){{ $w('open_none') }}@else<span class="font-medium text-amber-800">{{ $w('open_days') }}:</span> {{ Handover::days($open) }}@if (Route::has('panel.mess_meals.open') && \App\Support\Access\Access::allows('home.mess.meal.record')) <a href="{{ route('panel.mess_meals.open') }}" class="btn-link">{{ __('mess_people.members.meals') }}</a>@endif @endif</p>
    </section>
    @if ($runs)
        <div class="card max-w-2xl"><p>{{ $w('manager') }}</p><a href="{{ route('panel.mess_manager.index') }}" class="btn-primary mt-3">{{ __('mess_people.handover.title') }}</a></div>
    @else
        <form method="POST" action="{{ route('panel.mess_members.leave.store', $messMember) }}" class="card max-w-2xl" novalidate>@csrf
            <div class="max-w-sm"><x-form.date name="day" :label="__('mess_people.fields.day')" :value="$today" :max="$today" required :help="$w('day_help')" /></div>
            <p class="help mt-2">{{ $w('after') }}</p>
            <div class="mt-4 flex gap-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button><a href="{{ route('panel.mess_members.show', $messMember) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
