{{-- M81.16 One's own yearly contracts (/account/service_contracts). Needs $rows. Added by hand (batch 48). --}}
<x-layouts.market :title="__('service_contracts.mine')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.home') }}" class="hover:text-teal-700">← {{ __('account.menu') }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ __('service_contracts.mine') }}</h1>
        @if ($rows->isEmpty())<p class="mt-4 rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-600">{{ __('service_contracts.list.empty') }} <a href="{{ route('services.index') }}" class="font-medium text-teal-700 hover:underline">{{ __('service_contracts.list.find') }}</a></p>
        @else
            <ul class="mt-4 space-y-3">@foreach ($rows as $c)@include('service_plans::partials.row', ['url' => route('account.service_contracts.show', $c->number), 'who' => $c->provider_name])@endforeach</ul>
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
    </div>
</x-layouts.market>
