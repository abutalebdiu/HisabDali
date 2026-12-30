{{-- M07.03 "অগ্রিম মিলিয়ে নিন": what is taken off, before it is (MSG-M07.03-05). Written by hand (batch 50). --}}
@php use App\Modules\Ledger\Support\Money; @endphp

<x-layouts.panel :title="__('wage_advances.settle')">
    <a href="{{ route('panel.wage_advances.index') }}" class="btn-link !px-0">← {{ __('wage_advances.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('wage_advances.settle') }}</h1>
    <form method="POST" action="{{ route('panel.wage_advances.settle.store', $worker) }}" class="card max-w-xl space-y-4">
        @csrf <input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="seen" value="{{ $sum }}">
        <p>{{ __('wage_advances.settle_confirm', ['name' => $worker->name(), 'advance' => Money::show($out), 'owed' => Money::show($owed), 'amount' => Money::show($sum)]) }}</p>
        @foreach ($errors->all() as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('wage_advances.settle_yes') }}</button> <a href="{{ route('panel.workers.show', $worker) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
