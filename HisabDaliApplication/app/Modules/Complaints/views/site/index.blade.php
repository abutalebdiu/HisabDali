{{-- M20.01 "আমার অভিযোগ" (/account/complaints): this account's complaints, and a form for what is not about an order. Needs $complaints. Added by hand (batch 15). --}}
@php use App\Modules\Complaints\Models\Complaint; use App\Support\Display; @endphp
<x-layouts.site :title="__('complaint.mine')">
    @include('site.partials.page-head', ['heading' => __('complaint.mine'), 'intro' => __('complaint.buyer.intro'), 'parent' => [__('account.menu'), route('account.home')]])

    <section class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        <a href="{{ route('account.orders') }}" class="btn-secondary h-11 px-5">{{ __('complaint.buyer.orders') }}</a>

        @if ($complaints->isEmpty())
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('complaint.buyer.empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
                @foreach ($complaints as $complaint)
                    <li class="flex flex-wrap items-center gap-2 py-4 text-sm">
                        <span class="min-w-0 flex-1"><a href="{{ route('complaints.show', $complaint->number) }}" class="font-mono font-medium text-emerald-800 hover:underline">{{ $complaint->number }}</a>
                            <span class="block text-gray-600">{{ $complaint->kindLabel() }}@if ($complaint->isBy(Complaint::SELLER)) ({{ __('complaint_service.from_provider') }})@endif @if ($complaint->business) · {{ $complaint->business->name }}@endif · {{ Display::date($complaint->opened_at->copy()->timezone('Asia/Dhaka')) }}</span></span>
                        @include('complaints::partials.state')
                    </li>
                @endforeach
            </ul>
            {{ $complaints->links() }}
        @endif

        <form method="POST" action="{{ route('complaints.store') }}" enctype="multipart/form-data" class="space-y-4 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm" novalidate>
            @csrf
            <h2 class="text-lg font-bold text-gray-900">{{ __('complaint.buyer.new') }}</h2>
            <x-form.select name="kind" :label="__('complaint.about')" :options="collect(__('complaint.kinds'))->only(Complaint::OTHER_KINDS)->all()" required />
            @include('complaints::partials.words', ['id' => 'new'])
            <button type="submit" class="btn-primary">{{ __('complaint.buyer.send') }}</button>
        </form>
    </section>
</x-layouts.site>
