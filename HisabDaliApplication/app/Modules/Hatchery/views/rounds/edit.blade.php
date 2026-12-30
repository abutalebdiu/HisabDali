{{-- M85.05 What became known of a round. Needs $run, $ponds. Added by hand (batch 47). --}}
<x-layouts.panel :title="__('hatchery.edit_round')">
    <a href="{{ route('panel.hatchery.rounds.show', $run) }}" class="btn-link !px-0">← {{ __('hatchery.round') }}</a>
    <h1 class="my-3 text-xl font-semibold sm:text-2xl">{{ $run->species }} · {{ \App\Support\Display::date($run->day) }}</h1>
    <form method="POST" action="{{ route('panel.hatchery.rounds.update', $run) }}" class="card max-w-3xl space-y-3" novalidate>@csrf @method('PUT')
        @include('hatchery::rounds._work')
        <button type="submit" class="btn-primary">{{ __('hatchery.save') }}</button>
    </form>
</x-layouts.panel>
