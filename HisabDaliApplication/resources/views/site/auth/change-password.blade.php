{{--
    First log in with a temporary password from the shop owner (BN-08): the
    person picks their own password before anything else opens.
--}}
<x-layouts.site :title="__('site.auth.change_title')">
    <x-auth.shell side="change" :title="__('site.auth.change_title')" :intro="__('site.auth.change_intro')">
        <form method="POST" action="{{ route('password.change.store') }}" class="mt-6 space-y-4">
            @csrf
            <x-auth.input name="password" icon="lock" type="password" toggle :label="__('site.auth.new_password')" required minlength="8" maxlength="64" autocomplete="new-password" :help="__('site.auth.password_help')" />
            <x-auth.input name="password_confirmation" icon="lock" type="password" toggle :label="__('site.auth.confirm_password')" required minlength="8" maxlength="64" autocomplete="new-password" />
            <button type="submit" class="btn-primary h-12 w-full justify-center rounded-lg text-base">{{ __('site.auth.change_button') }}</button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="mt-6 text-center">
            @csrf
            <button class="text-sm font-medium text-gray-600 hover:underline">{{ __('site.auth.change_logout') }}</button>
        </form>
    </x-auth.shell>
</x-layouts.site>
