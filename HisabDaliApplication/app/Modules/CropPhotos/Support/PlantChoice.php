<?php

namespace App\Modules\CropPhotos\Support;

use App\Models\Crop;
use App\Models\Operation;
use App\Modules\Operations\Support\OperationSettings;
use Illuminate\Support\Str;

/**
 * M27.01, M27.04 Which plant is meant, in one list: the running crops of the
 * own fields first ("cycle:<id>"), then all crops ("crop:<id>"). For the
 * open business. Added by hand (batch 25).
 */
final class PlantChoice
{
    /** Running crop cycles kept in the list, the newest first. */
    private const CYCLES = 50;

    /** @return array{cycles: array<string, string>, crops: array<string, string>} */
    public static function options(): array
    {
        $cycles = Operation::query()->ofType(Operation::CROP_CYCLE)->whereNotNull('crop_id')->whereNotIn('status', OperationSettings::finalStatuses())
            ->orderByDesc('starts_on')->orderBy('id')->limit(self::CYCLES)->get(['id', 'title', 'code'])->mapWithKeys(fn (Operation $o) => ['cycle:'.$o->getKey() => (string) $o->title])->all();
        $crops = [];

        foreach (Crop::options() as $id => $name) {
            $crops['crop:'.$id] = $name;
        }

        return ['cycles' => $cycles, 'crops' => $crops];
    }

    /** @return array{crop_id: string, operation_id: ?string}|null null when it is not in the list */
    public static function resolve(mixed $value): ?array
    {
        [$kind, $id] = array_pad(explode(':', is_string($value) ? $value : '', 2), 2, '');

        if (! Str::isUuid($id)) {
            return null;
        }

        if ($kind === 'cycle') {
            $cycle = Operation::query()->ofType(Operation::CROP_CYCLE)->whereNotNull('crop_id')->find($id);

            return $cycle === null ? null : ['crop_id' => (string) $cycle->crop_id, 'operation_id' => (string) $cycle->getKey()];
        }

        return $kind === 'crop' && Crop::query()->active()->whereKey($id)->exists() ? ['crop_id' => $id, 'operation_id' => null] : null;
    }

    /** The crop a link names, by its key or id. */
    public static function cropId(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return Str::isUuid($value) ? $value : (($id = Crop::query()->where('key', $value)->value('id')) === null ? null : (string) $id);
    }

    public static function value(?string $cropId, ?string $operationId): ?string
    {
        return $operationId !== null ? 'cycle:'.$operationId : ($cropId !== null ? 'crop:'.$cropId : null);
    }
}
