{{-- M49.02 Before an SMS goes: to whom, the words, what it takes. Needs $rows, $cost, $text. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('coop_savings.sms.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coop_savings.sms.title') }}</h1>
    @include('coop_savings::partials.nav')
    <form method="POST" action="{{ route('panel.coop_savings.dues.sms') }}" class="card max-w-xl space-y-3 text-sm" novalidate>@csrf<input type="hidden" name="yes" value="1">
        <p>{{ __('coop_savings.sms.cost', ['n' => Display::number($cost['count']), 'parts' => Display::number($cost['segments']), 'balance' => Display::number($cost['balance'])]) }}</p>
        <p class="rounded-lg bg-gray-50 p-3">{{ $text }}</p>
        <ul class="list-inside list-disc text-gray-700">@foreach ($rows as $r)<li><input type="hidden" name="pick[]" value="{{ $r->id }}">{{ $r->name }}: {{ SheetList::sum($r->owed) }}</li>@endforeach</ul>
        @if ($cost['enough'])<button type="submit" class="btn-primary">{{ __('coop_savings.sms.yes', ['n' => Display::number($cost['count'])]) }}</button>@else<p class="alert-error" role="alert">{{ __('coop_savings.errors.sms_balance') }}</p>@endif
        <a href="{{ route('panel.coop_savings.dues') }}" class="btn-link">{{ __('ui.cancel') }}</a>
    </form>
</x-layouts.panel>
