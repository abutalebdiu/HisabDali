{{-- M43.03 On the page of a tag (laundry_pieces): where it is in the work and a press to move it on. Needs $piece with order. Added by hand (batch 27). --}}
@php use App\Modules\LaundryWork\Support\WorkSteps; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; @endphp
<section class="card">
    <p class="text-sm">{{ __('laundry_work.fields.step') }}: <strong>{{ WorkSteps::where($piece) }}</strong></p>
    @if (Access::allows('service.laundry.work.manage') && ! in_array($piece->state, ['given', 'damaged'], true) && $piece->order->state !== 'cancelled')
        <form method="POST" action="{{ route('panel.laundry_work.scanned') }}" class="mt-2 flex flex-wrap gap-2">@csrf<input type="hidden" name="tag" value="{{ $piece->tag }}">@foreach ([...WorkSteps::of(CurrentBusiness::get()), WorkSteps::READY] as $step)<button type="submit" name="step" value="{{ $step }}" class="btn-secondary">{{ __('laundry_work.press.'.$step) }}</button>@endforeach</form>
    @endif
    <p class="mt-2 text-sm"><a href="{{ route('panel.laundry_work.show', $piece->order_id) }}" class="btn-link !px-0">{{ __('laundry_work.steps_page') }}</a></p>
</section>
