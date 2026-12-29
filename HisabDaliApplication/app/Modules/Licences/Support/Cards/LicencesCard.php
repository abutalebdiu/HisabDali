<?php

namespace App\Modules\Licences\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Licences\Support\LicenceList;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;

/** M60.05, M61.05, M72.05 Dashboard: a usual paper of the shop, mill, storage or kiln that has ended or is not there. Hidden when there is none, and for who may not see the papers of the business. Added by hand (batch 37). */
final class LicencesCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $sees = array_filter(DocumentOwners::viewKeys($b), fn (string $key) => ReportAccess::holds($b, $u, $key)) !== [];
        $rows = $sees && LicenceList::parts($b) !== [] ? LicenceList::open($b) : [];

        return [
            'rows' => array_map(fn (array $r) => ['title' => $r['label'], 'sub' => (string) __('licences.states.'.$r['state']), 'url' => route('panel.licences.index'), 'tone' => $r['state'] === 'ended' ? 'bad' : null], array_slice($rows, 0, 5)),
            'empty' => $rows === [], 'more' => null, 'more_url' => route('panel.licences.index'),
        ];
    }
}
