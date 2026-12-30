<?php

namespace App\Modules\Locations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Locations\Support\Levels;
use App\Modules\Locations\Support\LocationSearch;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * M03.06 Dependent drop-down and search API (SRS Part 2a M03.06). Added by
 * hand. Read only, active places only (FR-M03.09-03), JSON:
 *
 *   GET …/locations/api/division                    → all divisions
 *   GET …/locations/api/district?parent={id}        → districts of a division
 *   GET …/locations/api/upazila?parent={id}         → upazilas of a district (and so on to village)
 *   GET …/locations/api/union/{id}                  → one place, a city ward with its metropolitan thanas
 *   GET …/locations/api/search?q=চর[&level=village][&district={id}][&limit=20]
 *
 * The same controller is mounted in the admin area (admin.locations.api_*)
 * and in the business panel (panel.locations.api_*), and is ready for a
 * public area (routes/site/locations.php, not loaded yet). Each answer is
 * {"data": [...]}; a bad request is 422 with "message" and "errors".
 * Not built for MS1: /locations/changes and /locations/bundle (offline app).
 */
class LocationApiController extends Controller
{
    public function children(Request $request, string $level): JsonResponse
    {
        $model = Levels::model($level);
        $parentLevel = Levels::parentOf($level);
        $parentId = null;

        if ($parentLevel !== null) {
            $check = Validator::make($request->query(), ['parent' => ['required', 'uuid']], [], ['parent' => __('locations.levels.'.$parentLevel)]);

            if ($check->fails()) {
                return $this->invalid($check->errors()->toArray());
            }

            $parentId = (string) $request->query('parent');
        }

        $rows = $model::query()
            ->active()
            ->pickable()
            ->when($parentLevel !== null, fn ($q) => $q->where($model::PARENT_KEY, $parentId))
            ->when($model::hasTypes(), fn ($q) => $q->byKind())
            ->when($level === 'union', fn ($q) => $q->with('thanas'))
            ->ordered()
            ->limit((int) config('hisabdali.locations.api_children_max'))
            ->get();

        return response()->json([
            'data' => $rows->map(fn (Model $row) => LocationSearch::row($row))->values(),
        ]);
    }

    /** One place with the ones above it; a city ward also with its metropolitan thanas (FR-M03.02-04, batch 50). */
    public function show(string $level, string $id): JsonResponse
    {
        $place = Levels::find($level, $id);
        abort_unless($place->isActive(), 404);

        return response()->json(['data' => LocationSearch::row($place, true)]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = (string) BanglaInput::text((string) $request->query('q', ''));
        $max = (int) config('hisabdali.locations.search_limit_max');

        $check = Validator::make(['q' => $q] + $request->only(['level', 'district', 'limit']), [
            'q' => ['required', 'string', 'max:'.config('hisabdali.locations.search_max_length')],
            'level' => ['nullable', 'in:'.str_replace('|', ',', Levels::PATTERN)],
            'district' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.$max],
        ], [], ['q' => __('locations.api.q')]);

        // §3.0.4: at least one Bangla letter or two Latin characters.
        $check->after(function ($v) use ($q) {
            if ($q !== '' && ! preg_match('/\p{Bengali}/u', $q) && mb_strlen($q) < 2) {
                $v->errors()->add('q', __('locations.api.q_short'));
            }
        });

        if ($check->fails()) {
            return $this->invalid($check->errors()->toArray());
        }

        $rows = LocationSearch::run(
            $q,
            $request->filled('level') ? [(string) $request->query('level')] : null,
            (int) ($request->query('limit') ?: config('hisabdali.locations.search_limit')),
            true,
            $request->filled('district') ? (string) $request->query('district') : null,
        );

        return response()->json([
            'data' => $rows->map(fn (Model $row) => LocationSearch::row($row, true))->values(),
            'message' => $rows->isEmpty() ? __('locations.api.none') : null,
        ]);
    }

    /** @param array<string, list<string>> $errors */
    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['message' => __('locations.api.invalid'), 'errors' => $errors], 422);
    }
}
