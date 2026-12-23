{{-- Where a wish for a service stands (the short form, no booking), for the one who sent it. Needs $message. Added by hand (batch 20). --}}
@php use App\Modules\SiteMessages\Support\SiteMessages; use App\Support\Display; @endphp
<x-layouts.market :title="__('market.booking.title')" active="services">
    <div class="mx-auto max-w-3xl">
        <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <p class="text-sm text-gray-500">{{ __('site_messages.request.number') }}</p>
            <h1 class="text-2xl font-bold tracking-wide text-gray-900">{{ Display::digits($message->number) }}</h1>
            <p class="mt-3 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-900" role="status">{{ __('site_messages.request.states.'.$message->state, ['hours' => Display::number((int) SiteMessages::setting('answer_hours'))]) }}</p>
            <p class="mt-3 text-sm text-gray-700">{{ __('site_messages.request.honest') }}</p>
        </section>
        <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('market.booking.details') }}</h2>
            <dl class="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                @foreach ($message->facts() as $label => $value)<dt class="text-gray-500">{{ $label }}</dt><dd class="break-words font-medium text-gray-900">{{ $value }}</dd>@endforeach
                @if (filled($message->body))<dt class="text-gray-500">{{ __('market.book.fields.problem') }}</dt><dd class="whitespace-pre-line break-words text-gray-900">{{ $message->body }}</dd>@endif
            </dl>
        </section>
        <p class="mt-5 text-sm text-gray-600">{{ __('site_messages.request.change') }} <a href="{{ route('site.contact') }}" class="font-medium text-teal-700 hover:underline">{{ __('site.contact.title') }}</a></p>
    </div>
</x-layouts.market>
