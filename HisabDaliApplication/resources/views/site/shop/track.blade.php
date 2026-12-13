{{-- PG-P17 Order tracking (sample steps until M17.03 order status and M19.04 courier tracking are live). A number not shaped HD-yymmdd-nnnn shows "not found". --}}
@php use App\Support\Display; @endphp

<x-layouts.shop :title="__('site.shop.track_title')">
    <div class="mx-auto max-w-2xl">
        <div class="rounded-3xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex items-center gap-3">
                @include('site.partials.icon-tile', ['icon' => 'truck'])
                <div class="min-w-0 flex-1">
                    <h1 class="text-2xl font-bold text-gray-900">{{ __('site.shop.track_title') }}</h1>
                    <p class="text-sm text-gray-600">{{ __('site.shop.track_text') }}</p>
                </div>
            </div>
            <form method="GET" action="{{ route('shop.track') }}" class="relative mt-6">
                <label for="track_no" class="sr-only">{{ __('site.shop.track_number') }}</label>
                <input id="track_no" type="text" name="number" value="{{ $number }}" maxlength="30" placeholder="HD-261213-1234" class="h-12 w-full rounded-xl border border-gray-300 bg-white pl-4 pr-28 text-base outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200">
                <button type="submit" class="btn-primary absolute right-1.5 top-1.5 h-9 w-24 justify-center">{{ __('site.shop.track_button') }}</button>
            </form>
        </div>

        @if ($notFound)
            <p class="mt-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-5 w-5 shrink-0']) <span class="min-w-0 flex-1">{{ __('account.track.not_found', ['number' => $number]) }}</span></p>
        @endif

        @if ($found)
            <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold text-gray-900">{{ __('site.checkout.order_number') }}: <span class="text-emerald-700">{{ $number }}</span></p>
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">{{ __('site.shop.track_sample') }}</span>
                </div>
                <ol class="mt-6 space-y-0">
                    @foreach (__('site.shop.track_steps') as $i => $s)
                        <li class="relative flex gap-4 pb-6 last:pb-0">
                            @if (! $loop->last)<span @class(['absolute left-4 top-9 h-full w-0.5', 'bg-emerald-500' => $i < 2, 'bg-gray-200' => $i >= 2])></span>@endif
                            <span @class(['relative z-10 grid h-8 w-8 shrink-0 place-items-center rounded-full text-sm font-semibold', 'bg-emerald-600 text-white' => $i < 3, 'bg-gray-200 text-gray-500' => $i >= 3])>@if ($i < 2)✓@else{{ Display::number($i + 1) }}@endif</span>
                            <div class="min-w-0 flex-1 pt-1">
                                <p @class(['font-medium', 'text-gray-900' => $i < 3, 'text-gray-400' => $i >= 3])>{{ $s['title'] }}</p>
                                <p class="text-sm text-gray-500">{{ $s['text'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif
    </div>
</x-layouts.shop>
