<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\Assets\Requests\AssetRequest;
use App\Modules\Assets\Requests\AssetStatusRequest;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Farm\Requests\PlotRequest;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncWriteException;
use Illuminate\Database\Eloquent\Model;

/**
 * Asset (M33.01; plots of M05.03): create, update, archive, delete.
 *  - land: the plot form (PlotRequest: area, unit, lat/lng, rent block)
 *    and the rent terms through LeaseTerms, as PlotController does;
 *  - other types: the asset form (AssetRequest) and AssetRegister.
 * archive takes payload reason (and on); AssetRegister::changeStatus
 * refuses an asset in use (MSG-M33.01-05) → INVALID_TRANSITION. delete is
 * AssetRegister::delete, refused while anything refers to the asset.
 * An edit away from "own" that clears the cost needs payload
 * confirm.cost_cleared = true, as the web asks (MSG-M33.01-08).
 * Added by hand.
 */
class AssetWriter extends BaseWriter
{
    private const FORM = ['name', 'ownership', 'owner_party_id', 'purchase_date', 'purchase_cost', 'district_id', 'upazila_id',
        'union_id', 'village_id', 'address', 'notes', 'attributes', 'area_value', 'area_unit', 'lat', 'lng'];

    protected function entity(): string
    {
        return 'asset';
    }

    protected function model(): string
    {
        return Asset::class;
    }

    protected function typeFields(): array
    {
        return ['asset_type'];
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        if (($data['asset_type'] ?? null) === 'land') {
            /** @var PlotRequest $request */
            $request = FormRunner::run(PlotRequest::class, $data, 'POST', [], $u);
            $plot = AssetRegister::create('land', $request->assetFields(), $request->typeAttributes(), $b, $clientUuid);

            if ($terms = $request->rentTerms()) {
                LeaseTerms::save($plot, $terms);
            }

            return $plot;
        }

        /** @var AssetRequest $request */
        $request = FormRunner::run(AssetRequest::class, $data, 'POST', [], $u);

        return AssetRegister::create($request->type(), $request->assetFields(), $request->typeAttributes(), $b, $clientUuid);
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Asset $record */
        if (! $record->isActive()) {
            throw SyncWriteException::notFound();
        }

        $values = array_intersect_key($this->formValues($record), array_flip(self::FORM));
        $payload = array_replace($values, $data);
        unset($payload['asset_type']);

        if ($record->isLand()) {
            /** @var PlotRequest $request */
            $request = FormRunner::run(PlotRequest::class, $payload, 'PUT', ['plot' => $record], $u);

            // FR-M05.03-08: leaving lease ends the rent reminders.
            if ($record->ownership === 'lease' && $request->input('ownership') !== 'lease') {
                LeaseTerms::endForOwnershipChange($record);
            }

            AssetRegister::update($record, $request->assetFields(), $request->typeAttributes(), $b);

            if ($terms = $request->rentTerms()) {
                LeaseTerms::save($record->refresh(), $terms);
            }

            return $record->refresh();
        }

        /** @var AssetRequest $request */
        $request = FormRunner::run(AssetRequest::class, $payload, 'PUT', ['asset' => $record], $u);

        return AssetRegister::update($record, $request->assetFields(), $request->typeAttributes(), $b);
    }

    protected function archiveRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Asset $record */
        $request = FormRunner::run(AssetStatusRequest::class, [
            'status' => Asset::ARCHIVED,
            'reason' => $data['reason'] ?? null,
            'on' => $data['on'] ?? null,
        ], 'POST', ['asset' => $record], $u);
        $v = $request->validated();

        return AssetRegister::changeStatus($record, Asset::ARCHIVED, $v['reason'] ?? null, $v['on'] ?? null);
    }

    protected function deleteRecord(Business $b, User $u, Model $record, array $data): void
    {
        /** @var Asset $record */
        AssetRegister::delete($record);
    }
}
