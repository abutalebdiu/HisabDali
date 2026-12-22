{{-- M15.14 "আমার দেখতে যাওয়া" (/shop/viewings): the visits of this account. Added by hand (batch 17). --}}
@php use App\Modules\BigListings\Models\ListingViewing; @endphp
<x-layouts.site :title="__('listing_viewings.mine')">
    @include('site.partials.page-head', ['heading' => __('listing_viewings.mine'), 'intro' => __('listing_viewings.mine_intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        @if ($viewings->isEmpty())
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('listing_viewings.mine_empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
                @foreach ($viewings as $viewing)
                    <li class="flex flex-wrap items-center gap-2 py-4 text-sm">
                        <span class="min-w-0 flex-1"><a href="{{ route('shop.viewings.show', $viewing->getKey()) }}" class="font-medium text-emerald-800 hover:underline">{{ $viewing->listing->title() }}</a>
                            <span class="block text-gray-600">{{ ListingViewing::timeText($viewing->at()) }}</span></span>
                        @include('big_listings::viewings._state')
                    </li>
                @endforeach
            </ul>
            {{ $viewings->links() }}
        @endif
    </section>
</x-layouts.site>
