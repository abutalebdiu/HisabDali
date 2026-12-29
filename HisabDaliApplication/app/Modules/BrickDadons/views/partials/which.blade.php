{{-- M72.03 Which button when: money given ahead is a loan, weekly money for food is wages paid ahead. Needs $paysWages. Added by hand (batch 42). --}}
<section class="card max-w-3xl text-sm">
    <h2 class="font-semibold">{{ __('brick_dadons.which.title') }}</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5"><li>{{ __('brick_dadons.which.dadon') }}</li><li>{{ __('brick_dadons.which.food') }}@if ($paysWages && \App\Support\Access\Access::allows('commerce.brick.wage.view') && \Illuminate\Support\Facades\Route::has('panel.brick_wages.pay')) <a href="{{ route('panel.brick_wages.pay') }}" class="btn-link !px-0">{{ __('brick_dadons.which.food_link') }}</a>@endif</li></ul>
</section>
