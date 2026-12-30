<?php

namespace App\Modules\Storefront\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Site\Unions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M16.02 (batch 50) The unions of one upazila for site.partials.union-select,
 * when somebody picks another upazila in the form of a shop or an ad. Names of
 * places only, out of the cache (Unions). Without javascript the list comes
 * with the next page. Added by hand.
 */
class UnionListController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) ? mb_substr($v, 0, 100) : null;
        [$district, $upazila] = [$text('district'), $text('upazila')];

        return response()->json(['data' => array_map(fn (string $name) => ['id' => $name, 'label' => Unions::label($district, $upazila, $name)], Unions::names($district, $upazila))]);
    }
}
