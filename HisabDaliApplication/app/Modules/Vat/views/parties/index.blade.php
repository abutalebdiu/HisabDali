{{--
    M13.18 BIN of buyers and suppliers, for the tax invoice and the
    registers. Written by hand.
--}}
<x-layouts.panel :title="__('vat.parties.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-3">{{ __('vat.parties.title') }}</h1>

    @include('vat::partials.nav')

    <p class="help mb-3">{{ __('vat.parties.help') }}</p>

    <form method="GET" action="{{ route('panel.vat.parties') }}" class="flex gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($parties->isEmpty())
        <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
    @else
        <form method="POST" action="{{ route('panel.vat.parties_update') }}" novalidate>
            @csrf
            @method('PUT')
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('vat.parties.party') }}</th>
                            <th>{{ __('vat.parties.bin') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parties as $party)
                            @php $id = (string) $party->getKey(); @endphp
                            <tr>
                                <td><label for="bin_{{ $id }}">{{ $party->name }}</label>@if ($party->mobile) <span class="text-xs text-gray-500">{{ \App\Support\Display::digits(\App\Support\Audit\Mask::mobile($party->mobile)) }}</span>@endif</td>
                                <td>
                                    <input id="bin_{{ $id }}" name="bins[{{ $id }}]" value="{{ old('bins.'.$id, $bins[$id] ?? '') }}" maxlength="30" inputmode="numeric" @class(['input', 'input-error' => $errors->has('bins.'.$id)])>
                                    @error('bins.'.$id)<p class="error">{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @allowed('core.ledger.vat.update')
            <div class="flex gap-2 mt-3">
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            </div>
            @endallowed
        </form>

        <div class="mt-4">{{ $parties->links() }}</div>
    @endif
</x-layouts.panel>
