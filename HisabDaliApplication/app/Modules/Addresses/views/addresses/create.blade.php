{{-- M03.10 A new saved address. In the shape of "php artisan hisab:crud addresses", written by hand (batch 13). Needs: $address, $first. --}}
<x-layouts.site :title="__('addresses.add')">
    @include('site.partials.page-head', ['heading' => __('addresses.add'), 'parent' => [__('addresses.title'), route('account.addresses.index')]])
    <section class="mx-auto max-w-2xl px-4 py-8">
        <form method="POST" action="{{ route('account.addresses.store') }}" class="card space-y-5">
            @include('addresses::addresses._form')
        </form>
    </section>
</x-layouts.site>
