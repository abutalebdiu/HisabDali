<?php

namespace App\Modules\Addresses\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addresses\Models\UserAddress;
use App\Modules\Addresses\Requests\AddressRequest;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\Addresses\Support\AddressException;
use App\Modules\Addresses\Support\AddressSettings;
use App\Support\Display;
use App\Support\Site\Upazilas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M03.10 "আমার ঠিকানা" on the website (/account/addresses). In the shape of "php
 * artisan hisab:crud addresses", written by hand (batch 13): the person's
 * own addresses only (somebody else's is 404), and "make default" beside
 * add, edit and delete. A new one starts from the person's own district and
 * upazila (FR-M03.10-02).
 */
class AddressController extends Controller
{
    public function index(Request $request): View
    {
        return view('addresses::addresses.index', [
            'addresses' => Addresses::list($request->user()),
            'full' => Addresses::full($request->user()),
            'max' => (int) AddressSettings::get('max'),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (Addresses::full($request->user())) {
            return redirect()->route('account.addresses.index')->with('error', __('addresses.full', ['max' => Display::number((int) AddressSettings::get('max'))]));
        }

        $user = $request->user();
        $address = new UserAddress;

        if (Upazilas::valid($user->district, $user->upazila)) {
            $address->fill(['district' => $user->district, 'upazila' => $user->upazila]);
        }

        return view('addresses::addresses.create', ['address' => $address, 'first' => Addresses::list($user)->isEmpty()]);
    }

    public function store(AddressRequest $request): RedirectResponse
    {
        try {
            $address = Addresses::create($request->user(), $request->address(), $request->boolean('is_default'));
        } catch (AddressException $e) {
            return redirect()->route('account.addresses.index')->with('error', $e->getMessage());
        }

        return redirect()->route('account.addresses.index')->with('status', __('addresses.saved', ['label' => $this->name($address)]));
    }

    public function edit(Request $request, string $address): View
    {
        return view('addresses::addresses.edit', ['address' => $this->mine($request, $address), 'first' => false]);
    }

    public function update(AddressRequest $request, string $address): RedirectResponse
    {
        $row = Addresses::update($request->user(), $this->mine($request, $address), $request->address(), $request->boolean('is_default'));

        return redirect()->route('account.addresses.index')->with('status', __('addresses.saved', ['label' => $this->name($row)]));
    }

    public function makeDefault(Request $request, string $address): RedirectResponse
    {
        $row = $this->mine($request, $address);
        Addresses::makeDefault($request->user(), $row);

        return redirect()->route('account.addresses.index')->with('status', __('addresses.made_default', ['label' => $this->name($row)]));
    }

    public function destroy(Request $request, string $address): RedirectResponse
    {
        $row = $this->mine($request, $address);
        Addresses::delete($request->user(), $row);

        return redirect()->route('account.addresses.index')->with('status', __('addresses.deleted', ['label' => $this->name($row)]));
    }

    private function mine(Request $request, string $id): UserAddress
    {
        return UserAddress::query()->where('user_id', $request->user()->getKey())->findOrFail($id);
    }

    private function name(UserAddress $address): string
    {
        return $address->names()[app()->getLocale() === 'en' ? 'en' : 'bn'];
    }
}
