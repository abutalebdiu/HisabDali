{{-- M58.01 A new cow: a name is enough. Generated with hisab:crud, changed by hand (batch 35). --}}
<x-layouts.panel :title="__('dairy_cows.new')">
    <a href="{{ route('panel.dairy_cows.index') }}" class="btn-link !px-0">← {{ __('dairy_cows.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('dairy_cows.new') }}</h1>
    <form method="POST" action="{{ route('panel.dairy_cows.store') }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form', 'form_key'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @include('dairy_cows::dairy_cows._form')
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
    <script>
        (() => { const box = document.querySelector('[data-buy]'); box && document.querySelectorAll('[name="got"]').forEach((r) => r.addEventListener('change', () => { box.open = r.value === 'bought'; })); })();
    </script>
</x-layouts.panel>
