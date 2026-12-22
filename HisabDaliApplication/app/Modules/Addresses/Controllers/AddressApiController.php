<?php

namespace App\Modules\Addresses\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addresses\Models\UserAddress;
use App\Modules\Addresses\Requests\AddressRequest;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\Addresses\Support\AddressException;
use App\Modules\Addresses\Support\AddressSettings;
use App\Support\BanglaInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Added by hand (batch 13): saved addresses for the app (SRS M03.10 §10),
 * in the pattern of Profile's ProfileApiController: session sign-in, errors
 * as {"error": {"code": "VALIDATION_FAILED", "message", "fields"}}.
 *
 *   GET    /account/api/me/addresses         account.api.addresses
 *   POST   /account/api/me/addresses         account.api.addresses_store
 *   PATCH  /account/api/me/addresses/{id}    account.api.addresses_update   (only the keys sent change)
 *   DELETE /account/api/me/addresses/{id}    account.api.addresses_destroy
 */
class AddressApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => Addresses::list($request->user())->map($this->row(...))->values(),
            'meta' => ['max' => (int) AddressSettings::get('max')],
        ], 200, ['Cache-Control' => 'private, no-cache']);
    }

    public function store(Request $request): JsonResponse
    {
        [$data, $errors] = $this->read($request);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        try {
            $row = Addresses::create($request->user(), $data, $request->boolean('is_default'));
        } catch (AddressException $e) {
            return $this->invalid(['label' => [$e->getMessage()]]);
        }

        return response()->json($this->row($row), 201);
    }

    public function update(Request $request, string $address): JsonResponse
    {
        $row = $this->mine($request, $address);
        [$data, $errors] = $this->read($request, $row);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        return response()->json($this->row(Addresses::update($request->user(), $row, $data, $request->boolean('is_default'))));
    }

    public function destroy(Request $request, string $address): JsonResponse
    {
        Addresses::delete($request->user(), $this->mine($request, $address));

        return response()->json(null, 204);
    }

    /** @return array{0: array<string, string>, 1: array<string, mixed>} the clean values, and what is wrong with them */
    private function read(Request $request, ?UserAddress $row = null): array
    {
        $input = $request->only(['label', 'district', 'upazila', 'address_line', 'is_default']);

        foreach (['label', 'upazila', 'address_line'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = BanglaInput::text($input[$field]);
            }
        }

        // A new district needs a new upazila with it: the saved one belongs to the old district.
        if ($row !== null && array_key_exists('district', $input) && $input['district'] !== $row->district) {
            $input += ['upazila' => null];
        }

        $check = Validator::make($input, AddressRequest::fieldRules($input['district'] ?? $row?->district, $row !== null), [], __('addresses.fields'));

        return $check->fails() ? [[], $check->errors()->toArray()] : [array_diff_key($check->validated(), ['is_default' => true]), []];
    }

    private function mine(Request $request, string $id): UserAddress
    {
        return UserAddress::query()->where('user_id', $request->user()->getKey())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function row(UserAddress $a): array
    {
        return [
            'id' => (string) $a->getKey(),
            'label' => $a->label,
            'label_bn' => $a->names()['bn'],
            'label_en' => $a->names()['en'],
            'district' => $a->district,
            'upazila' => $a->upazila,
            'address_line' => $a->address_line,
            'is_default' => (bool) $a->is_default,
            'updated_at' => $a->updated_at?->toIso8601String(),
        ];
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['error' => [
            'code' => 'VALIDATION_FAILED',
            'message' => __('addresses.invalid'),
            'fields' => array_map(fn ($messages) => (string) (((array) $messages)[0] ?? ''), $errors),
        ]], 422);
    }
}
