{{-- M43.03 On the page of an order (laundry_orders): how far the work is, the next press, the way to all steps. Needs $order with pieces. Added by hand (batch 27). --}}
@if ($order->state !== 'cancelled')
    @php $steps = \App\Modules\LaundryWork\Support\WorkSteps::of(\App\Support\Access\CurrentBusiness::get()); @endphp
    <section class="card" aria-label="{{ __('laundry_work.title') }}">
        @include('laundry_work::partials.progress')
        @allowed('service.laundry.work.manage')<div class="mt-2">@include('laundry_work::partials.buttons', ['to' => 'show'])</div>@endallowed
        <p class="mt-2 text-sm"><a href="{{ route('panel.laundry_work.show', $order) }}" class="btn-link !px-0">{{ __('laundry_work.steps_page') }}</a></p>
    </section>
@endif
