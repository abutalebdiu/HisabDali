{{-- M20.01 One complaint for the one who made it. Needs $complaint, $messages, $mayReopen. Added by hand (batch 15). --}}
@php
    use App\Modules\Complaints\Models\Complaint; use App\Modules\Complaints\Support\ComplaintSettings; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $order = $complaint->order;
    $own = $complaint->isBy(Complaint::BUYER);
@endphp
<x-layouts.shop :title="$complaint->number">
    <div class="mx-auto max-w-3xl space-y-5">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-bold text-gray-900">{{ __('complaint.title') }} <span class="font-mono text-emerald-800">{{ $complaint->number }}</span></h1>
                <span>@include('complaints::partials.state')</span>
            </div>
            <p class="mt-2 text-gray-700">{{ $complaint->kindLabel() }}@if ($complaint->business) · {{ $complaint->business->name }}@endif @if ($order) · <span class="font-mono">{{ $order->number }}</span>@endif @if ($complaint->booking) · {{ $complaint->booking->words() }}, <span class="font-mono">{{ $complaint->booking->number }}</span>@endif</p>
            @unless ($own)<p class="mt-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('complaint_service.buyer.about_you') }}</p>@endunless
            @if ($complaint->isOpen())
                <p @class(['mt-2 text-sm', 'text-gray-600' => ! $complaint->isLate(), 'text-rose-700' => $complaint->isLate()])>{{ __('complaint.buyer.'.($complaint->isLate() ? 'was_due' : 'due'), ['time' => $time($complaint->due_by)]) }}</p>
            @elseif ($complaint->result)
                <p class="mt-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><span class="font-semibold">{{ $complaint->says('results.'.$complaint->result) }}</span></p>
            @endif
        </section>

        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            @include('complaints::partials.thread', ['viewer' => 'buyer', 'photoRoute' => 'complaints.photo'])

            @if ($complaint->isOpen() || $mayReopen)
                <form method="POST" action="{{ route($complaint->isOpen() ? 'complaints.write' : 'complaints.reopen', $complaint->number) }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-5" novalidate>
                    @csrf
                    @unless ($complaint->isOpen())<p class="text-sm text-gray-600">{{ __('complaint.buyer.reopen_help', ['time' => $time($complaint->closed_at->copy()->addDays((int) ComplaintSettings::get('reopen_days')))]) }}</p>@endunless
                    @include('complaints::partials.words', ['id' => 'more', 'service' => $complaint->isService(), 'label' => __('complaint.buyer.'.($complaint->isOpen() ? 'write' : 'reopen'))])
                    <button type="submit" class="btn-primary">{{ __('complaint.buyer.'.($complaint->isOpen() ? 'write_send' : 'reopen')) }}</button>
                </form>
            @endif
        </section>

        @if ($complaint->isOpen() && $own)
            <section class="flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ route('complaints.solve', $complaint->number) }}">@csrf<button type="submit" class="btn-secondary h-11">{{ __('complaint.buyer.solve') }}</button></form>
                @if ($complaint->support_since === null)<form method="POST" action="{{ route('complaints.help', $complaint->number) }}">@csrf<button type="submit" class="btn-secondary h-11">{{ __('complaint.buyer.get_help') }}</button></form>@endif
                <span class="text-xs text-gray-500">{{ __('complaint.buyer.solve_help') }}</span>
            </section>
        @endif

        @includeIf('service_warranty::partials.comp_told', ['side' => 'buyer'])
        @if ($order?->shopOrder)@include('disputes::partials.buyer', ['order' => $order->shopOrder, 'part' => $order])@endif

        <div class="grid gap-3 sm:grid-cols-2">
            @if ($complaint->booking)<a href="{{ route('services.booking', $complaint->booking->number) }}" class="btn-secondary h-12 justify-center">{{ $complaint->says('buyer.back_order') }}</a>@endif
            @if ($order?->shopOrder)<a href="{{ route('shop.order', $order->shopOrder->number) }}#{{ $order->number }}" class="btn-secondary h-12 justify-center">{{ __('complaint.buyer.back_order') }}</a>@endif
            @auth('web')<a href="{{ route('complaints.index') }}" class="btn-secondary h-12 justify-center">{{ __('complaint.mine') }}</a>@endauth
        </div>
    </div>
</x-layouts.shop>
