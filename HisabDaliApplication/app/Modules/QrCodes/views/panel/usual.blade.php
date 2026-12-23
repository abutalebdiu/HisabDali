{{-- M35.02, M35.03 What each kind of page shows, and the agreement about the farm's name. Needs $kinds, $mayPrivate, $consent, $history. Added by hand (batch 18). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('core.qr.code.update'); $day = fn ($at) => Display::date($at?->copy()->timezone('Asia/Dhaka')); @endphp
<x-layouts.panel :title="__('qr_codes.usual.title')">
    <a href="{{ route('panel.qr_codes.index') }}" class="btn-link !px-0">← {{ __('qr_codes.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ __('qr_codes.usual.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_codes.usual.intro') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        @foreach ($kinds as $kind => $shows)
            <form method="POST" action="{{ route('panel.qr_codes.usual.save', $kind) }}" class="card">
                @csrf
                @method('PUT')
                <h2 class="mb-3 font-semibold">{{ __('qr_codes.kinds.'.$kind) }}</h2>
                @include('qr_codes::panel._switches', ['prefix' => $kind, 'locked' => ! $may])
                @if ($may)<button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>@endif
            </form>
        @endforeach
    </div>
    <p class="help mt-3 max-w-3xl">{{ __('qr_codes.usual.never') }}</p>
    @include('qr_messages::panel._usual')

    @if (isset($kinds['lot']))
        <section id="consent" class="card mt-4 max-w-3xl scroll-mt-24 text-sm">
            <h2 class="font-semibold">{{ __('qr_codes.consent.title') }}</h2>
            <p class="mt-1 text-gray-600">{{ __('qr_codes.consent.intro') }}</p>
            @if ($consent !== null)
                <p class="mt-3 font-medium text-emerald-800">{{ __('qr_codes.consent.given', ['date' => $day($consent->given_at), 'name' => $consent->giver?->name ?? '—']) }}</p>
                @allowed('core.qr.consent.update')
                    <form method="POST" action="{{ route('panel.qr_codes.consent.withdraw') }}" class="mt-2">@csrf @method('DELETE')<button class="btn-secondary !text-red-700">{{ __('qr_codes.consent.withdraw') }}</button><p class="help">{{ __('qr_codes.consent.withdraw_help') }}</p></form>
                @endallowed
            @elseif (Access::allows('core.qr.consent.update'))
                <form method="POST" action="{{ route('panel.qr_codes.consent') }}" class="mt-3">
                    @csrf
                    <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" name="agree" value="1" class="mt-0.5 h-4 w-4 accent-emerald-600"> <span>{{ __('qr_codes.consent.agree') }}</span></label>
                    @error('agree')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary mt-3">{{ __('qr_codes.consent.give') }}</button>
                </form>
            @else
                <p class="mt-3 text-gray-600">{{ __('qr_codes.consent.only_owner') }}</p>
            @endif
            @if ($history->isNotEmpty())
                <ul class="mt-3 list-disc ps-5 text-xs text-gray-500">@foreach ($history as $old)<li>{{ __('qr_codes.consent.old', ['from' => $day($old->given_at), 'to' => $day($old->withdrawn_at)]) }}</li>@endforeach</ul>
            @endif
        </section>
    @endif
</x-layouts.panel>
