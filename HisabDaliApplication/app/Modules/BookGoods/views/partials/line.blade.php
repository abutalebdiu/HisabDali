{{-- M66.01 One line under the name of an item: author, publisher, class, edition; nothing for other businesses. Needs $itemId. Added by hand (batch 39). --}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M66') && ($bookGood = \App\Modules\BookGoods\Support\BookShelf::of(\App\Support\Access\CurrentBusiness::get(), [(string) $itemId])->first()) !== null)
    <p class="mb-3 text-sm text-gray-600"><a href="{{ route('panel.book_goods.show', $itemId) }}" class="btn-link !px-0">{{ $bookGood->what() ?: __('book_goods.options.kind.'.$bookGood->kind) }}</a>@if ($bookGood->isOld()) · {{ __('book_goods.old') }}@endif</p>
@endif
