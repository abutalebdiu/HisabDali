{{-- M03.10 Change a saved address. In the shape of "php artisan hisab:crud addresses", written by hand (batch 13). Needs: $address, $first (false). --}}
<x-layouts.site :title="__('addresses.edit')">
    @include('site.partials.page-head', ['heading' => __('addresses.edit'), 'parent' => [__('addresses.title'), route('account.addresses.index')]])
    <section class="mx-auto max-w-2xl px-4 py-8">
        <form method="POST" action="{{ route('account.addresses.update', $address->id) }}" class="card space-y-5">
            @method('PUT')
            @include('addresses::addresses._form')
        </form>
    </section>
</x-layouts.site>
