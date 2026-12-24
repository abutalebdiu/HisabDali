{{-- M49.02 What members had saved before HisabDali (/panel/coop_savings/old). Needs what RateController::old gives. Added by hand (batch 30). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('coop_savings.old.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_savings.old.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_savings.old.help') }}</p>
    @include('coop_savings::partials.nav')
    @include('coop_savings::partials.filter', ['route' => 'panel.coop_savings.old'])
    @if ($written > 0)<p class="mb-3 text-sm text-emerald-800">{{ __('coop_savings.old.written', ['n' => Display::number($written)]) }}</p>@endif
    @if ($people->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words !== '' || $group ? __('ui.no_match') : __('coop_savings.old.none') }}</p>@else
    <form method="POST" action="{{ route('panel.coop_savings.old.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <div class="card sm:max-w-sm"><x-form.date name="day" :label="__('coop_savings.old.day')" :value="$today" :help="__('coop_savings.old.day_help')" required /></div>
        @error('rows')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($people as $p)
            <li class="flex flex-wrap items-center gap-3 px-4 py-3"><label for="rows_{{ $p->getKey() }}__main_" class="min-w-0 flex-1 font-medium">{{ $p->member_number ? Display::number($p->member_number).'. ' : '' }}{{ $p->name }}</label><div class="w-36"><x-form.number :name="'rows['.$p->getKey().'][main]'" :id="'rows_'.$p->getKey().'__main_'" /></div></li>
        @endforeach</ul>
        <p class="text-sm text-gray-600">{{ __('coop_savings.old.no_cash') }} @if (Route::has('panel.opening_balances.create'))<a href="{{ route('panel.opening_balances.create') }}" class="underline">{{ __('coop_savings.old.cash_page') }}</a>@endif</p>
        <button type="submit" class="btn-primary">{{ __('coop_savings.buttons.old') }}</button>
    </form>
    <div class="mt-3">{{ $people->links() }}</div>@endif
</x-layouts.panel>
