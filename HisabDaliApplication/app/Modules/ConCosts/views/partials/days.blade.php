{{-- M45.02 From and to. Needs $filter. Added by hand (batch 28). --}}
@foreach (['from', 'to'] as $end)<div><label for="cost_{{ $end }}" class="label">{{ __('con_costs.fields.'.$end) }}</label><input type="date" id="cost_{{ $end }}" name="{{ $end }}" value="{{ $filter[$end] }}" class="input"></div>@endforeach
