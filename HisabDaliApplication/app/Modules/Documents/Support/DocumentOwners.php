<?php

namespace App\Modules\Documents\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Models\Membership;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Parties\Models\Party;
use App\Modules\Travellers\Models\Traveller;
use App\Support\Access\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * M34.01 What a document's owner record is, who may see its papers, and
 * whether papers may be added to it (FR-M34.01-01, -05; BR-M34.01-02).
 * Added by hand.
 *
 * Seeing a document needs core.document.document.view and the view right
 * on the owner record (a plot's papers: agri.farm.plot.view; a party's:
 * core.party.party.view ...). Farm and plot photos follow the document
 * keys (M05.04 §7), so adding needs only core.document.document.create.
 */
class DocumentOwners
{
    /**
     * Keys of which one is enough to see the owner record. The farm page
     * shows the business's photos to anyone who can see the farm (M05.01).
     *
     * @return non-empty-list<string>
     */
    public static function viewKeys(Model $owner): array
    {
        return match (true) {
            // Batch 30 (M48.07): the deeds of a mosque's land and buildings.
            $owner instanceof Asset && \App\Modules\MosqueAssets\Support\AssetPapers::covers($owner) => [\App\Modules\MosqueAssets\Support\AssetPapers::KEY],
            $owner instanceof Asset => [AssetTypes::permission($owner->asset_type, 'view')],
            $owner instanceof Party => ['core.party.party.view'],
            $owner instanceof Membership => ['core.business.member.view'],
            $owner instanceof Business => ['core.business.profile.view', 'agri.farm.farm.view'],
            $owner instanceof \App\Modules\Hr\Models\Employee => ['hr.employee.view'],
            $owner instanceof Traveller => ['service.travel.traveller.view'],
            // Batch 31 (M49.06): signed minutes.
            $owner instanceof \App\Modules\Meetings\Models\Meeting => [\App\Modules\CommunityPeople\Support\CommunityAccess::key('meeting.view')],
            // Batch 28 (M45.01): the contract and the drawings of a contractor's project.
            $owner instanceof \App\Models\Operation && $owner->operation_type === \App\Models\Operation::PROJECT => ['service.contractor.project.view'],
            default => ['core.document.document.view'],
        };
    }

    /** May the signed-in person see this owner's documents? */
    public static function canView(Model $owner): bool
    {
        // Batch 34 (M56.02): the pictures of the own papers are seen, added and removed on their own page only.
        return ! $owner instanceof \App\Modules\MyPapers\Models\MyPaper
            // Batch 50: nor the photos of an entry (RecordPhotos).
            && ! in_array(Document::ownerTypeOf($owner), RecordPhotos::TYPES, true) && Access::allows('core.document.document.view') && Access::allowsAny(self::viewKeys($owner))
            // Batch 34 (M55.01): nor of somebody who is here only for a role the reader may not see.
            && (! $owner instanceof Party || Party::query()->shown()->whereKey($owner->getKey())->exists())
            // Batch 28 (M45.01): who sees only the own sites sees no papers of another one.
            && (! $owner instanceof \App\Models\Operation || $owner->operation_type !== \App\Models\Operation::PROJECT || \App\Modules\ConProjects\Support\Projects::ofOperation((string) $owner->getKey()) !== null);
    }

    /**
     * May the signed-in person open the file itself? Whoever sees the paper may, but a traveller's passport or visa is a
     * picture of its number: that needs service.travel.traveller.reveal (M44.02, batch 27).
     */
    public static function canOpenFile(?Model $owner): bool
    {
        return ! $owner instanceof Traveller || Access::allows('service.travel.traveller.reveal');
    }

    /** May the signed-in person add, change or remove papers of this record, besides the right on documents? (batch 27) */
    public static function canChange(?Model $owner): bool
    {
        return (! $owner instanceof Traveller || Access::allows('service.travel.traveller.manage'))
            && (! $owner instanceof \App\Modules\Meetings\Models\Meeting || \App\Modules\CommunityPeople\Support\CommunityAccess::allows('meeting.manage'));
    }

    /** May papers be added to it now? Not to an archived, sold or retired record (BR-M34.01-02, MSG-M34.01-10). */
    public static function acceptsNew(Model $owner): bool
    {
        return match (true) {
            $owner instanceof Asset => $owner->isActive(),
            $owner instanceof Party => ! $owner->isArchived(),
            $owner instanceof Membership => $owner->status !== Membership::REMOVED,
            $owner instanceof \App\Modules\Hr\Models\Employee => ! $owner->isLeft(),
            $owner instanceof Traveller => $owner->active,
            $owner instanceof \App\Modules\Meetings\Models\Meeting => $owner->wasHeld(),
            default => true,
        };
    }

    /** "উত্তরের জমি (PL-001)", "করিম মিয়া", "রহিম খামার". */
    public static function label(?Model $owner): string
    {
        return match (true) {
            $owner === null => '—',
            $owner instanceof Asset => $owner->name.' ('.$owner->code.')',
            $owner instanceof Business, $owner instanceof Party, $owner instanceof Membership => (string) $owner->name,
            $owner instanceof \App\Modules\Hr\Models\Employee, $owner instanceof Traveller => $owner->displayName(),
            $owner instanceof \App\Modules\Meetings\Models\Meeting => $owner->label(),
            default => (string) ($owner->getAttribute('title') ?? $owner->getAttribute('name') ?? $owner->getKey()),
        };
    }

    /** "জমি", "পার্টি" ... the kind of owner, for MSG-M34.01-10. */
    public static function kindLabel(?Model $owner): string
    {
        if ($owner instanceof Asset) {
            return $owner->typeLabel();
        }

        $type = $owner ? Document::ownerTypeOf($owner) : null;

        return $type ? __('documents.owner_types.'.$type) : '';
    }

    /** Page of the owner record, or null when there is none to link. */
    public static function url(?Model $owner): ?string
    {
        $route = match (true) {
            $owner instanceof Asset && \App\Modules\MosqueAssets\Support\AssetPapers::covers($owner) => 'panel.mosque_assets.show',
            $owner instanceof Asset => $owner->isLand() ? 'panel.plots.show' : 'panel.assets.show',
            $owner instanceof Party => 'panel.parties.show',
            $owner instanceof Membership => 'panel.staff.show',
            $owner instanceof \App\Modules\Hr\Models\Employee => 'panel.employees.show',
            $owner instanceof Traveller => 'panel.travellers.show',
            $owner instanceof \App\Modules\Meetings\Models\Meeting => 'panel.meetings.show',
            $owner instanceof \App\Models\Operation && $owner->operation_type === \App\Models\Operation::PROJECT => 'panel.con_projects.show',
            $owner instanceof Business => Route::has('panel.farm.show') && $owner->type === 'farm' ? 'panel.farm.show' : 'panel.business.show',
            default => null,
        };

        if ($route === null || ! Route::has($route)) {
            return null;
        }

        if ($owner instanceof \App\Models\Operation) {
            $project = \App\Modules\ConProjects\Support\Projects::ofOperation((string) $owner->getKey());

            return $project === null ? null : route($route, $project);
        }

        return $owner instanceof Business ? route($route) : route($route, $owner);
    }

    /**
     * Owner records of a list of documents of one business, keyed "type:id".
     *
     * @param  iterable<Document>  $documents
     * @return array<string, Model>
     */
    public static function map(iterable $documents, string $businessId): array
    {
        $owners = [];

        foreach (collect($documents)->groupBy('documentable_type') as $type => $rows) {
            $class = Document::OWNER_TYPES[$type] ?? null;
            if ($class === null || ! class_exists($class)) {
                continue;
            }
            $ids = $rows->pluck('documentable_id')->unique()->values()->all();
            $models = $type === 'business'
                ? Business::query()->whereKey($businessId)->get()
                : $class::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($ids)->get();
            foreach ($models as $model) {
                $owners[$type.':'.$model->getKey()] = $model;
            }
        }

        return $owners;
    }

    /**
     * Every type a paper may have now, plus "photo" (the catalog, M34.03).
     *
     * @return array<string, string> key => label
     */
    public static function kinds(): array
    {
        return DocumentTypes::options();
    }
}
