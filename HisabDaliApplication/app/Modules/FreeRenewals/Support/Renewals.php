<?php

namespace App\Modules\FreeRenewals\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\FreeRenewals\Models\FreeRenewalStep;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M47.05 The only writer of free_renewals and free_renewal_steps.
 *
 * Renewed: the new last day takes the place of the old one, which stays in
 * the history. In the same press, on wish: the cost as an ordinary expense
 * (5977, with the project) and a draft invoice for the client. A bill of the
 * provider goes to M34 as a paper of the client without a last day, so
 * nobody is reminded twice. Prices never go into the audit log. Added by
 * hand (batch 29).
 */
final class Renewals
{
    public const COST = '5977';

    /** Renewals the member may see: with "own projects only" those of the own projects, and those of no project. @return Builder<FreeRenewal> */
    public static function seen(Business $business): Builder
    {
        return FreeRenewal::query()->withoutGlobalScope('business')->where('free_renewals.business_id', $business->getKey())
            ->where(fn ($q) => $q->whereNull('free_renewals.project_id')->orWhereIn('free_renewals.project_id', Projects::seen($business)->select('free_projects.id')));
    }

    /**
     * @param  array<string, mixed>  $data  party_id, project_id, kind, name, provider, payer, ends_on, months, auto_renew, cost_minor, cost_currency, price_minor, price_currency, notes, form_key
     *
     * @throws \App\Modules\FreeProjects\Support\FreeException client, project
     */
    public static function add(Business $business, array $data, string $userId): FreeRenewal
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['free_renewal.'.$business->getKey().'.'.$data['form_key']]);
            $old = FreeRenewal::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($old !== null) {
                return $old;
            }

            $renewal = new FreeRenewal;
            $renewal->forceFill(['business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'created_by' => $userId] + self::columns($business, $data))->save();
            Audit::record('service.freelance.renewal.added', $renewal, summary: __('free_renewals.audit.added', ['name' => $renewal->name, 'date' => Display::date($renewal->ends_on)], 'bn'), business: $business);

            return $renewal;
        });
    }

    /** @param array<string, mixed> $data as add(); the last day too, when it was written wrong */
    public static function change(FreeRenewal $renewal, array $data): FreeRenewal
    {
        return DB::transaction(function () use ($renewal, $data) {
            $row = self::lock($renewal);
            $before = $row->ends_on->toDateString();
            $row->forceFill(self::columns(Business::query()->findOrFail($row->business_id), $data, $row));

            if ($row->isDirty()) {
                $row->save();
                $after = $row->ends_on->toDateString();
                Audit::record('service.freelance.renewal.changed', $row, summary: __('free_renewals.audit.changed', ['name' => $row->name], 'bn'), changes: $before === $after ? [] : ['ends_on' => [$before, $after]], business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /**
     * Renewed. $cost: what was paid now, in taka; $draft: an invoice for the client is begun.
     *
     * @param  array{until: string, day: string, key: string, note?: ?string}  $data
     * @param  array{paisa: int, account_id: string}|null  $cost
     *
     * @throws \App\Modules\FreeProjects\Support\FreeException|\App\Modules\Ledger\Support\PostingException ended, not_later, client_pays, no_price
     */
    public static function renew(FreeRenewal $renewal, array $data, ?array $cost, bool $draft, string $userId): FreeRenewalStep
    {
        return DB::transaction(function () use ($renewal, $data, $cost, $draft, $userId) {
            $row = self::lock($renewal);
            $old = FreeRenewalStep::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['key'])->first();

            if ($old !== null) {
                return $old;
            }

            $row->isActive() || throw Refuse::because('ended');
            $from = $row->ends_on->toDateString();
            $data['until'] > $from || throw Refuse::because('not_later', ['date' => Display::date($row->ends_on)], 'until');
            $cost === null || $row->payer === FreeRenewal::US || throw Refuse::because('client_pays', [], 'cost');
            ! $draft || $row->price_minor !== null || throw Refuse::because('no_price', [], 'draft');
            $business = Business::query()->findOrFail($row->business_id);

            $step = new FreeRenewalStep;
            $step->forceFill(['business_id' => $row->business_id, 'renewal_id' => $row->getKey(), 'from_on' => $from, 'until_on' => $data['until'], 'done_on' => $data['day'], 'note' => $data['note'] ?? null, 'form_key' => $data['key'], 'created_by' => $userId])->save();
            $voucher = $cost === null ? null : self::expense($business, $row, $data, $cost, $userId);
            $invoice = $draft ? Invoices::draft($business, ['party_id' => (string) $row->party_id, 'project_id' => $row->project_id === null || ! $row->project?->isOpen() ? null : (string) $row->project_id, 'currency' => $row->price_currency,
                'lines' => [['words' => self::invoiceWords($row, $from, $data['until']), 'qty' => '1', 'price_minor' => $row->price_minor, 'source' => 'renewal', 'source_ids' => [(string) $step->getKey()]]]], $userId) : null;
            $step->forceFill(['voucher_id' => $voucher?->getKey(), 'invoice_id' => $invoice?->getKey()])->save();
            $row->forceFill(['ends_on' => $data['until']])->save();
            Audit::record('service.freelance.renewal.renewed', $row, summary: __('free_renewals.audit.renewed', ['name' => $row->name, 'date' => Display::date($row->ends_on)], 'bn'), changes: ['ends_on' => [$from, $data['until']]], business: $business);

            return $step;
        });
    }

    /** The last renewal was a mistake: the old last day is back, its expense taken back; a draft invoice stays for the person to see to. @throws \App\Modules\FreeProjects\Support\FreeException not_last */
    public static function undo(FreeRenewalStep $step, string $reason, string $userId): FreeRenewalStep
    {
        return DB::transaction(function () use ($step, $reason, $userId) {
            $row = self::lock($step->renewal);
            $step->refresh();
            $last = $row->steps()->whereNull('undone_at')->orderByDesc('until_on')->orderByDesc('created_at')->first();
            $step->stands() && $last?->is($step) && $row->ends_on->equalTo($step->until_on) || throw Refuse::because('not_last');
            $step->voucher?->isPosted() && Vouchers::reverse($step->voucher, $reason, $userId);
            $step->forceFill(['undone_at' => now(), 'undo_reason' => $reason])->save();
            $row->forceFill(['ends_on' => $step->from_on->toDateString()])->save();
            Audit::record('service.freelance.renewal.undone', $row, summary: __('free_renewals.audit.undone', ['name' => $row->name], 'bn'), changes: ['ends_on' => [$step->until_on->toDateString(), $step->from_on->toDateString()]], meta: ['reason' => $reason], business: (string) $row->business_id);

            return $step;
        });
    }

    /** Not renewed any more, or taken up again. */
    public static function end(FreeRenewal $renewal, bool $end, ?string $reason): FreeRenewal
    {
        return DB::transaction(function () use ($renewal, $end, $reason) {
            $row = self::lock($renewal);

            if ($row->isActive() === $end) {
                $row->forceFill(['state' => $end ? FreeRenewal::ENDED : FreeRenewal::ACTIVE, 'state_reason' => $end ? $reason : null])->save();
                Audit::record('service.freelance.renewal.'.($end ? 'ended' : 'reopened'), $row, summary: __('free_renewals.audit.'.($end ? 'ended' : 'reopened'), ['name' => $row->name], 'bn'), meta: array_filter(['reason' => $reason]), business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /** These were told of their last day (RenewalNews). @param list<array{0: FreeRenewal, 1: int}> $rows with the step */
    public static function told(array $rows): void
    {
        foreach ($rows as [$row, $step]) {
            FreeRenewal::query()->withoutGlobalScope('business')->whereKey($row->getKey())->where('ends_on', $row->ends_on->toDateString())->update(['told_for' => $row->ends_on->toDateString(), 'told_step' => $step]);
        }
    }

    /** A bill of the provider, kept with the papers of the client (M34) and without a last day there. The file was checked by the request. */
    public static function paper(FreeRenewal $renewal, UploadedFile $file, string $day): Document
    {
        return DocumentStore::store($file, $renewal->party, ['kind' => 'other', 'title' => mb_substr($renewal->label(), 0, 100), 'taken_on' => $day], Business::query()->findOrFail($renewal->business_id));
    }

    /** The usual next last day: the same day so many months on, inside its month. */
    public static function next(FreeRenewal $renewal): string
    {
        return CarbonImmutable::parse($renewal->ends_on->toDateString())->addMonthsNoOverflow($renewal->months)->toDateString();
    }

    /** "1 year", "6 months", "২ বছর". */
    public static function length(int $months, ?string $locale = null): string
    {
        $years = $months % 12 === 0;
        $n = $years ? intdiv($months, 12) : $months;

        return trans_choice('free_renewals.length.'.($years ? 'years' : 'months'), $n, ['n' => \App\Modules\Notifications\Support\Render::digits((string) $n, $locale ?? app()->getLocale())], $locale);
    }

    private static function lock(FreeRenewal $renewal): FreeRenewal
    {
        return FreeRenewal::query()->withoutGlobalScope('business')->whereKey($renewal->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $data @param array{paisa: int, account_id: string} $cost */
    private static function expense(Business $business, FreeRenewal $row, array $data, array $cost, string $userId): \App\Models\Voucher
    {
        return CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $data['day'], 'operation_id' => $row->project_id !== null && $row->project?->isOpen() ? (string) $row->project_id : null, 'client_uuid' => $data['key'],
            'notes' => mb_substr(implode(', ', array_filter([$row->name, __('free_renewals.kinds.'.$row->kind, [], 'bn'), $row->provider, $data['note'] ?? null])), 0, 200),
            'lines' => [['account_id' => (string) SystemAccounts::ensure($business, self::COST)->getKey(), 'amount_paisa' => $cost['paisa'], 'description' => mb_substr($row->name, 0, 190)]],
            'payments' => [['account_id' => $cost['account_id'], 'amount_paisa' => $cost['paisa']]],
        ], $userId);
    }

    /** The line of the invoice, in the language of the client's papers. */
    private static function invoiceWords(FreeRenewal $row, string $from, string $until): string
    {
        $lang = FreeClient::of($row->party)->paperLang();
        $day = fn (string $d) => \App\Modules\Notifications\Support\Render::digits(CarbonImmutable::parse($d)->format('d-m-Y'), $lang);

        return (string) __('free_renewals.invoice_line', ['name' => $row->name, 'kind' => $row->kindLabel($lang), 'from' => $day($from), 'until' => $day($until)], $lang);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(Business $business, array $data, ?FreeRenewal $row = null): array
    {
        Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['party_id'])->exists() || throw Refuse::because('client', [], 'party_id');
        $project = blank($data['project_id'] ?? null) ? null : FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['project_id']);
        blank($data['project_id'] ?? null) || ($project !== null && (string) $project->party_id === (string) $data['party_id']) || throw Refuse::because('project', [], 'project_id');
        [$cost, $price] = [($data['cost_minor'] ?? 0) > 0 ? $data['cost_minor'] : null, ($data['price_minor'] ?? 0) > 0 ? $data['price_minor'] : null];

        return ['party_id' => $data['party_id'], 'project_id' => $project?->getKey(), 'kind' => $data['kind'], 'name' => $data['name'], 'provider' => $data['provider'] ?? null, 'payer' => $data['payer'], 'ends_on' => $data['ends_on'], 'months' => $data['months'], 'auto_renew' => (bool) ($data['auto_renew'] ?? false),
            'cost_minor' => $cost, 'cost_currency' => $cost === null ? null : $data['cost_currency'], 'price_minor' => $price, 'price_currency' => $price === null ? null : $data['price_currency'], 'notes' => $data['notes'] ?? null];
    }
}
