{{-- M22.04 What a buyer wants to hear about their orders (/account/order_messages). Needs $optional, $must, $stopped. Added by hand (batch 15). --}}
@php use App\Modules\OrderMessages\Support\OrderEvents; @endphp
<x-layouts.site :title="__('order_messages.mine.title')">
    @include('site.partials.page-head', ['heading' => __('order_messages.mine.title'), 'intro' => __('order_messages.mine.intro'), 'parent' => [__('addresses.back'), route('account.home')]])

    <section class="mx-auto max-w-2xl px-4 py-8">
        <form method="POST" action="{{ route('account.messages.update') }}" class="card">
            @csrf
            @method('PUT')
            <ul class="divide-y divide-gray-100">
                @foreach ($optional as $event)
                    <li><label class="flex items-center gap-3 py-3"><input type="checkbox" name="events[]" value="{{ $event }}" @checked(! in_array($event, $stopped, true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> <span>{{ OrderEvents::label(OrderEvents::BUYER, $event) }}</span></label></li>
                @endforeach
            </ul>
            <button type="submit" class="btn-primary mt-3 h-11">{{ __('order_messages.save') }}</button>
        </form>
        <div class="mt-6 rounded-xl bg-gray-50 p-4 text-sm text-gray-700">
            <p class="font-medium">{{ __('order_messages.mine.must') }}:</p>
            <ul class="mt-2 list-disc pl-5">@foreach ($must as $event)<li>{{ OrderEvents::label(OrderEvents::BUYER, $event) }}</li>@endforeach</ul>
        </div>
    </section>
</x-layouts.site>
