{{-- M30.02 Finishing a batch or a cycle: what is left has to be sold or explained. Needs $batch, $unit, $key, $heads, $mayTrade. Added by hand (batch 25). --}}
@php use App\Support\Display; $pond = $unit->isPond(); $today = now('Asia/Dhaka')->toDateString(); $title = __($pond ? 'livestock_books.finish.title_pond' : 'livestock_books.finish.title'); @endphp
<x-layouts.panel :title="$title">
    <a href="{{ url()->previous(route('panel.livestock_books.trades.index')) }}" class="btn-link !px-0">← {{ $unit->asset->name }}: {{ $batch->operation->title }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('livestock_books.finish.intro') }}</p>
    <form method="POST" action="{{ route('panel.livestock_books.close', $batch) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        @if ($heads->alive > 0)
            <p class="font-medium text-amber-900">{{ __($pond ? 'livestock_books.finish.left_fish' : 'livestock_books.finish.left', ['n' => Display::number($heads->alive)]) }} {{ __('livestock_books.finish.where') }}</p>
            @if ($mayTrade)<a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => $key]) }}" class="btn-primary">{{ __('livestock_books.finish.sell_first') }}</a>@endif
            <x-form.text name="left_reason" :label="__('livestock_books.finish.explain')" :help="__('livestock_books.finish.explain_help')" maxlength="200" />
        @else<p class="font-medium text-emerald-800">{{ __('livestock_books.finish.none_left') }}</p>@endif
        <div class="sm:w-1/2"><x-form.date name="on" :label="__('livestock_books.finish.day')" :value="$today" :max="$today" required /></div>
        <button type="submit" class="btn-secondary">{{ __('livestock_books.finish.button') }}</button>
    </form>
</x-layouts.panel>
