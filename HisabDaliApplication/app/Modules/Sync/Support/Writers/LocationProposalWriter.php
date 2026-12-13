<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Villages\Models\VillageProposal;
use App\Modules\Villages\Requests\VillageProposalRequest;
use Illuminate\Database\Eloquent\Model;

/**
 * Village proposal (M03.07, MS1 sync entity location_proposal): create only.
 * The payload is the proposal form (VillageProposalRequest); the same
 * pending proposal sent again answers the first one. Proposals belong to
 * their proposer, so find() looks by proposer, not business. Added by hand.
 */
class LocationProposalWriter extends BaseWriter
{
    private ?User $user = null;

    protected function entity(): string
    {
        return 'location_proposal';
    }

    protected function model(): string
    {
        return VillageProposal::class;
    }

    public function __invoke(string $op, Business $business, User $user, array $data, string $clientUuid, ?Model $record = null): ?Model
    {
        $this->user = $user;

        return parent::__invoke($op, $business, $user, $data, $clientUuid, $record);
    }

    public function find(Business $business, string $id): ?Model
    {
        if (! \Illuminate\Support\Str::isUuid($id)) {
            return null;
        }

        $query = VillageProposal::query()->withoutGlobalScopes()->whereKey(strtolower($id));

        return $this->user ? $query->where('proposed_by', $this->user->getKey())->first() : $query->first();
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $request = FormRunner::run(VillageProposalRequest::class, $data, 'POST', [], $u);

        if ($first = $request->repeated()) {
            return $first;
        }

        $proposal = new VillageProposal($request->validated());
        $proposal->id = $clientUuid;
        $proposal->forceFill([
            'business_id' => $b->getKey(),
            'proposed_by' => $u->getKey(),
            'status' => VillageProposal::PENDING,
        ])->save();

        return $proposal;
    }
}
