<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Support\BanglaInput;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M47.02 Reading for the pages: invoices and money by state, client and words. Added by hand (batch 29). */
final class InvoiceList
{
    public const SHOW = ['draft', 'open', 'late', 'paid', 'cancelled'];

    /** @param array{show?: ?string, party?: ?string, project?: ?string, q?: ?string} $by */
    public static function page(Business $business, array $by): LengthAwarePaginator
    {
        $show = $by['show'] ?? null;
        $term = trim((string) ($by['q'] ?? ''));

        return Invoices::seen($business)
            ->when($by['party'] ?? null, fn ($q, $id) => $q->where('party_id', $id))->when($by['project'] ?? null, fn ($q, $id) => $q->where('project_id', $id))
            ->when(in_array($show, ['open', 'late'], true), fn ($q) => $q->where('state', FreeInvoice::ISSUED)->whereRaw('total_minor > '.Invoices::PAID))
            ->when($show === 'late', fn ($q) => $q->where('due_on', '<', FreeSettings::today()))
            ->when($show === 'paid', fn ($q) => $q->where('state', FreeInvoice::ISSUED)->whereRaw('total_minor <= '.Invoices::PAID))
            ->when(in_array($show, ['draft', 'cancelled'], true), fn ($q) => $q->where('state', $show))
            ->when($show === null, fn ($q) => $q->where('state', '!=', FreeInvoice::CANCELLED))
            ->when($term !== '', fn ($q) => $q->where(fn (Builder $w) => self::words($w, $term)))
            ->with(['party', 'project', 'voucher'])->orderByRaw("case when state = 'draft' then 0 else 1 end")->orderByDesc('issued_on')->orderByDesc('created_at')->orderBy('id')->paginate((int) FreeSettings::get('per_page'))->withQueryString();
    }

    private static function words(Builder $query, string $term): void
    {
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';
        $query->whereHas('voucher', fn ($v) => $v->whereRaw('lower(number) like ?', [$latin]))->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))->orWhereHas('project', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]));
    }

    /** In taka over all the member may see. @return array{due: int, late: int, advance: int} */
    public static function sums(Business $business): array
    {
        $open = self::due($business);

        return ['due' => (int) $open->sum('due_paisa'), 'late' => (int) $open->filter(fn (FreeInvoice $i) => $i->due_on->toDateString() < FreeSettings::today())->sum('due_paisa'), 'advance' => (int) self::lots($business)->sum('left_paisa')];
    }

    /** Open invoices the member may see. @return Collection<int, FreeInvoice> */
    public static function due(Business $business, ?string $partyId = null): Collection
    {
        $seen = array_flip(Invoices::seen($business)->where('state', FreeInvoice::ISSUED)->when($partyId, fn ($q) => $q->where('party_id', $partyId))->pluck('id')->all());

        return Invoices::open($business, $partyId)->filter(fn (FreeInvoice $i) => isset($seen[(string) $i->getKey()]))->values();
    }

    /** Advances the member may see. @return Collection<int, FreeReceipt> */
    public static function lots(Business $business, ?string $partyId = null, ?string $currency = null): Collection
    {
        $lots = Receipts::lots($business, $partyId, $currency);
        $seen = array_flip(Projects::seen($business)->whereIn('free_projects.id', $lots->pluck('lot_project_id')->filter()->all())->pluck('id')->all());

        return $lots->filter(fn (FreeReceipt $r) => $r->lot_project_id === null || isset($seen[$r->lot_project_id]))->values();
    }

    public static function receipts(Business $business, ?string $partyId, bool $missing): LengthAwarePaginator
    {
        return Receipts::seen($business)->when($partyId, fn ($q) => $q->where('party_id', $partyId))
            ->when($missing, fn ($q) => $q->standing()->where('kind', FreeReceipt::PAYMENT)->where('currency', '!=', 'BDT')->whereNotNull('account_id')->whereNull('certificate_got_at'))
            ->with(['party', 'account', 'voucher'])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) FreeSettings::get('per_page'))->withQueryString();
    }

    /** Projects of one client for a picker, also finished ones. @return array<string, string> */
    public static function projects(Business $business, string $partyId, bool $open = false): array
    {
        return Projects::seen($business)->where('party_id', $partyId)->when($open, fn ($q) => $q->inState(...FreeProject::OPEN))->orderByDesc('starts_on')->orderBy('name')->pluck('name', 'id')->all();
    }
}
