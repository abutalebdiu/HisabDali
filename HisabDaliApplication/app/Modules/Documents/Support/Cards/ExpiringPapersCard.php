<?php

namespace App\Modules\Documents\Support\Cards;

use App\Models\Business;
use App\Models\Document;
use App\Models\User;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\ExpiryList;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * M34.04 Dashboard card "কাগজের মেয়াদ": papers that ended or end within
 * documents.expiry.soon_days, soonest first, at most card_max rows and
 * "আরও nটা". Hidden when there are none (empty: hide). Only papers of
 * records the person may see (ExpiryList::visible). No money. Added by hand
 * (batch 11).
 */
final class ExpiringPapersCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $until = CarbonImmutable::parse(DocumentSettings::today())->addDays((int) DocumentSettings::get('soon_days'))->toDateString();
        $query = ExpiryList::state(ExpiryList::visible($b, fn (string $key) => ReportAccess::holds($b, $u, $key)), ExpiryList::ALL)
            ->where('expires_on', '<=', $until);

        $total = (clone $query)->count();
        $documents = ExpiryList::ordered($query)->limit((int) DocumentSettings::get('card_max'))->get();
        $owners = DocumentOwners::map($documents, (string) $b->getKey());

        $rows = $documents->map(function (Document $document) use ($owners) {
            $left = (int) $document->daysLeft();
            $when = match (true) {
                $left < 0 => __('documents.expiry.over', ['days' => Display::number((string) abs($left))]),
                $left === 0 => __('documents.expiry.today'),
                default => __('documents.expiry.left', ['days' => Display::number((string) $left)]),
            };

            return [
                'title' => $document->displayTitle(),
                'sub' => $when.' · '.DocumentOwners::label($owners[$document->documentable_type.':'.$document->documentable_id] ?? null),
                'url' => Route::has('panel.documents.show') ? route('panel.documents.show', $document) : null,
                'tone' => $left < 0 ? 'bad' : null,
            ];
        })->all();

        return [
            'rows' => $rows,
            'empty' => $total === 0,
            'more' => $total > count($rows) ? __('documents.expiry.card.more', ['n' => Display::number((string) ($total - count($rows)))]) : null,
            'more_url' => Route::has('panel.documents.expiry') ? route('panel.documents.expiry') : null,
        ];
    }
}
