{{-- M56.03 After "হয়েছে" and the like: one press back. Needs $from (day or list). Added by hand (batch 34). --}}
@php $undo = session('task_undo'); @endphp
@if (is_array($undo))
    <form method="POST" action="{{ route('panel.my_tasks.reopen', $undo['id']) }}" class="mb-3">@csrf @if ($undo['day'])<input type="hidden" name="day" value="{{ $undo['day'] }}">@endif<input type="hidden" name="from" value="{{ $from }}"><button type="submit" class="btn-secondary">{{ __('my_tasks.press.undo') }}</button></form>
@endif
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
