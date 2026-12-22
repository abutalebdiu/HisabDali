{{-- M24.09 The heading, the three parts and the days of the delivery desk. Needs $active; with days also $from, $to, $district. Added by hand (batch 17). --}}
@php use App\Support\Access\Access; use App\Support\Site\Locations; @endphp
<h1 class="text-xl font-semibold">{{ __('delivery_desk.title') }}</h1>
<p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('delivery_desk.intro') }}</p>
<nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('delivery_desk.title') }}">
    @foreach (['index', 'couriers', 'agents'] as $tab)
        @continue($tab === 'agents' && ! Access::allows('admin.agent.view'))
        <a href="{{ route('admin.delivery_desk.'.$tab) }}" @class(['rounded-full px-3 py-1.5 text-sm', 'bg-indigo-600 text-white' => $active === $tab, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $active !== $tab]) @if ($active === $tab) aria-current="page" @endif>{{ __('delivery_desk.tabs.'.$tab) }}</a>
    @endforeach
</nav>
@isset($from)
    <form method="GET" action="{{ route('admin.delivery_desk.'.$active) }}" class="card mb-4 grid gap-3 sm:grid-cols-4">
        <x-form.date name="from" :label="__('delivery_desk.from')" :value="$from" />
        <x-form.date name="to" :label="__('delivery_desk.to')" :value="$to" />
        <x-form.select name="district" :label="__('delivery_desk.district')" :value="$district" :options="['' => __('delivery_desk.all_districts')] + Locations::options()" />
        <div class="self-end"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></div>
    </form>
@endisset
