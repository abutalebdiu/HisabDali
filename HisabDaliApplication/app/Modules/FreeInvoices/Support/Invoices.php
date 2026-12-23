<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeInvoiceLine;
use App\Modules\FreeInvoices\Models\FreeReceiptRow;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTime\Support\Time;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M47.02 Invoices of a freelancer or an IT agency, the only writer of
 * free_invoices and their lines:
 *
 *     draft ─▶ issued      (in the books: voucher free_invoice, its number is the number of the invoice)
 *     draft ─▶ cancelled   (thrown away; no number was used)
 *     issued ─▶ cancelled  (the voucher was taken back, from any page: InvoiceKeeper)
 *
 * An issued one is never changed: it is taken back and copied. What is paid
 * is asked of the money steps that stand (Receipts), never kept here. While
 * an invoice is not cancelled its milestones, hours and renewals are billed
 * and come on no other invoice. Added by hand (batch 29).
 */
final class Invoices
{
    public const MAX_LINES = 60;

    private const TABLES = ['milestone' => 'free_milestones', 'time' => 'free_times'];

    /** One thousand million units of a currency: enough, and every sum stays a whole number. */
    private const MOST = 100_000_000_000;

    /**
     * A new draft. Marks the milestones and hours of its lines as billed.
     *
     * @param  array{party_id: string, project_id?: ?string, currency: string, lines: list<array{words: string, qty?: string, price_minor: int, source?: ?string, source_ids?: ?list<string>}>, discount_minor?: int, language?: ?string, show_taka?: bool, note?: ?string, due_on?: ?string, form_key?: ?string}  $data  source milestone, time, renewal or null
     *
     * @throws FreeException
     */
    public static function draft(Business $business, array $data, string $userId): FreeInvoice
    {
        $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['party_id']) ?? throw ClientBooks::no('client', [], 'party_id');

        return ClientBooks::once((string) $business->getKey(), (string) $party->getKey(), FreeInvoice::class, $data['form_key'] ?? null, function (string $key) use ($business, $party, $data, $userId) {
            $project = self::project($business, $party, $data['project_id'] ?? null);
            $invoice = new FreeInvoice;
            $invoice->forceFill(['id' => $invoice->newUniqueId(), 'business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'form_key' => $key, 'created_by' => $userId])->setRelation('party', $party);
            self::fill($business, $invoice, $project, $data + ['language' => FreeClient::of($party)->paperLang()], $userId);
            self::audit($business, $invoice, 'created');

            return $invoice;
        });
    }

    /**
     * A draft is written anew. A line with "keep" (the id of a line it has) goes on standing for the same milestones or hours.
     *
     * @param  array<string, mixed>  $data  as draft(), without the client
     *
     * @throws FreeException
     */
    public static function change(FreeInvoice $invoice, array $data, string $userId): FreeInvoice
    {
        return self::under($invoice, function (FreeInvoice $row, Business $business) use ($data, $userId) {
            $row->isDraft() || throw ClientBooks::no('not_draft', ['state' => $row->stateLabel()]);
            self::fill($business, $row, self::project($business, $row->party, $data['project_id'] ?? null), $data + ['language' => $row->language], $userId);
            self::audit($business, $row, 'updated');

            return $row;
        });
    }

    /**
     * The invoice goes out: into the books at the rate of the day.
     *
     * @param  array{day: string, rate?: ?string, due_on?: ?string}  $data
     *
     * @throws FreeException not_draft, nothing, rate, rate_low, due_before
     */
    public static function issue(FreeInvoice $invoice, array $data, string $userId): FreeInvoice
    {
        return self::under($invoice, function (FreeInvoice $row, Business $business) use ($data, $userId) {
            if ($row->isIssued()) {
                return $row;
            }

            $row->isDraft() || throw ClientBooks::no('not_draft', ['state' => $row->stateLabel()]);
            $row->total_minor > 0 || throw ClientBooks::no('nothing');
            self::project($business, $row->party, $row->project_id === null ? null : (string) $row->project_id);
            $rate = ClientBooks::rate($row->currency, $data['rate'] ?? null);
            $due = $data['due_on'] ?? $row->due_on?->toDateString() ?? self::dueDay($business, $data['day']);
            $due >= $data['day'] || throw ClientBooks::no('due_before', ['day' => Display::date(CarbonImmutable::parse($data['day']))], 'due_on');
            $paisa = Fx::paisa($row->total_minor, $rate);
            $project = $row->project_id === null ? null : (string) $row->project_id;
            $words = $row->isForeign() ? Fx::showFull($row->total_minor, $row->currency, 'bn').', '.Fx::showRate($rate, $row->currency) : null;
            $voucher = ClientBooks::write($business, 'free_invoice', (string) $row->party_id, $project, $data['day'], [
                ClientBooks::line($business, ClientBooks::DUE, 'debit', $paisa, $project),
                ClientBooks::line($business, ClientBooks::INCOME, 'credit', $paisa, $project, $words),
            ], $userId, implode(', ', array_filter([$row->party->name, $row->project?->name, $words])), ['free_invoice_id' => (string) $row->getKey()], (string) $row->getKey());
            $row->forceFill(['state' => FreeInvoice::ISSUED, 'rate' => $rate, 'total_paisa' => $paisa, 'issued_on' => $data['day'], 'due_on' => $due, 'voucher_id' => $voucher->getKey()])->save();
            $row->setRelation('voucher', $voucher);
            self::audit($business, $row, 'issued');

            return $row;
        });
    }

    /** A draft nobody needs. Its milestones and hours are free again. @throws FreeException */
    public static function drop(FreeInvoice $invoice): FreeInvoice
    {
        return self::under($invoice, function (FreeInvoice $row, Business $business) {
            if ($row->state === FreeInvoice::CANCELLED) {
                return $row;
            }

            $row->isDraft() || throw ClientBooks::no('not_draft', ['state' => $row->stateLabel()]);
            self::gone($row);
            self::audit($business, $row, 'dropped');

            return $row;
        });
    }

    /**
     * An issued invoice is taken back. When something was paid on it, that
     * money first becomes an advance of the client ($keepMoney is the yes).
     *
     * @throws FreeException paid_on
     */
    public static function cancel(FreeInvoice $invoice, string $reason, string $userId, bool $keepMoney = false): FreeInvoice
    {
        return DB::transaction(function () use ($invoice, $reason, $userId, $keepMoney) {
            ClientBooks::client((string) $invoice->business_id, (string) $invoice->party_id);
            $row = FreeInvoice::query()->withoutGlobalScope('business')->findOrFail($invoice->getKey());

            if ($row->state === FreeInvoice::CANCELLED) {
                return $row;
            }

            $row->isIssued() || throw ClientBooks::no('not_issued');
            $paid = self::standing([$row])[(string) $row->getKey()]['paid_minor'];

            if ($paid > 0) {
                $keepMoney || throw ClientBooks::no('paid_on', ['amount' => Fx::show($paid, $row->currency)], 'keep_money');
                Receipts::release($row, $reason, $userId);
            }

            Vouchers::reverse($row->voucher, $reason, $userId);

            return $row->refresh();
        });
    }

    /** Its voucher was taken back. Called by InvoiceKeeper only. */
    public static function cancelled(FreeInvoice $invoice, ?string $reason): void
    {
        self::gone($invoice, $reason);
    }

    /** The same lines on a new draft; what they stood for is not billed twice. @throws FreeException */
    public static function copy(FreeInvoice $invoice, string $userId, string $key): FreeInvoice
    {
        $free = $invoice->state === FreeInvoice::CANCELLED;
        $lines = $invoice->lines->map(function (FreeInvoiceLine $l) use ($free) {
            // Of a cancelled invoice the milestones and hours are free: the copy takes those that still are.
            $ids = $free && $l->source !== null ? (array) $l->source_ids : [];
            $ids = $ids === [] || self::of($l->source, $ids) !== [] || ($l->source !== 'renewal' && DB::table(self::TABLES[$l->source])->whereIn('id', $ids)->whereNull('invoice_id')->count() !== count($ids)) ? [] : $ids;

            return ['words' => $l->words, 'qty' => $l->qtyText(), 'price_minor' => $l->price_minor, 'source' => $ids === [] ? null : $l->source, 'source_ids' => $ids];
        })->all();

        return self::draft(Business::query()->findOrFail($invoice->business_id), ['party_id' => (string) $invoice->party_id, 'project_id' => $invoice->project_id, 'currency' => $invoice->currency, 'lines' => $lines, 'discount_minor' => $invoice->discount_minor, 'language' => $invoice->language, 'show_taka' => $invoice->show_taka, 'note' => $invoice->note, 'form_key' => $key], $userId);
    }

    /** Ticked by the person who sent it; the software sends nothing. */
    public static function sent(FreeInvoice $invoice, bool $sent, string $userId): void
    {
        self::under($invoice, function (FreeInvoice $row, Business $business) use ($sent, $userId) {
            $row->isIssued() || throw ClientBooks::no('not_issued');

            if (($row->sent_at !== null) !== $sent) {
                $row->forceFill(['sent_at' => $sent ? now() : null, 'sent_by' => $sent ? $userId : null])->save();
                self::audit($business, $row, $sent ? 'sent' : 'unsent');
            }

            return $row;
        });
    }

    // ------------------------------------------------------------------ asked

    /** Issued ones not paid in full, oldest first, each with due_minor and due_paisa. @return Collection<int, FreeInvoice> */
    public static function open(Business $business, ?string $partyId = null, ?string $currency = null): Collection
    {
        $rows = FreeInvoice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', FreeInvoice::ISSUED)->when($partyId, fn ($q) => $q->where('party_id', $partyId))->when($currency, fn ($q) => $q->where('currency', $currency))
            ->whereRaw('total_minor > '.self::PAID)->with(['party', 'project', 'voucher'])->orderBy('issued_on')->orderBy('created_at')->orderBy('id')->get();
        $stand = self::standing($rows);

        return $rows->each(fn (FreeInvoice $i) => $i->setAttribute('due_minor', $stand[(string) $i->getKey()]['due_minor'])->setAttribute('due_paisa', $stand[(string) $i->getKey()]['due_paisa'])->syncOriginal());
    }

    /** What standing money steps paid on an invoice, for a where. */
    public const PAID = "(select coalesce(sum(w.minor), 0) from free_receipt_rows w join free_receipts r on r.id = w.receipt_id join vouchers v on v.id = r.voucher_id and v.status = 'posted' where w.invoice_id = free_invoices.id)";

    /** Paid and still to come, in the currency and in taka as booked. @param iterable<FreeInvoice> $invoices @return array<string, array{paid_minor: int, paid_paisa: int, due_minor: int, due_paisa: int}> by invoice id */
    public static function standing(iterable $invoices): array
    {
        $invoices = collect($invoices);
        $paid = $invoices->isEmpty() ? collect() : FreeReceiptRow::query()->withoutGlobalScope('business')->standing()->whereIn('invoice_id', $invoices->map(fn (FreeInvoice $i) => (string) $i->getKey())->all())->groupBy('invoice_id')->selectRaw('invoice_id, SUM(minor) AS minor, SUM(paisa) AS paisa')->toBase()->get()->keyBy('invoice_id');

        return $invoices->mapWithKeys(function (FreeInvoice $i) use ($paid) {
            $of = $paid[(string) $i->getKey()] ?? null;
            [$minor, $paisa] = [(int) ($of->minor ?? 0), (int) ($of->paisa ?? 0)];

            return [(string) $i->getKey() => ['paid_minor' => $minor, 'paid_paisa' => $paisa, 'due_minor' => $i->isIssued() ? $i->total_minor - $minor : 0, 'due_paisa' => $i->isIssued() ? (int) $i->total_paisa - $paisa : 0]];
        })->all();
    }

    /** draft, cancelled, paid, late, part or open. @param array{paid_minor: int, due_minor: int} $stand of standing() */
    public static function status(FreeInvoice $invoice, array $stand): string
    {
        return match (true) {
            ! $invoice->isIssued() => $invoice->state,
            $stand['due_minor'] <= 0 => 'paid',
            $invoice->due_on !== null && $invoice->due_on->toDateString() < FreeSettings::today() => 'late',
            default => $stand['paid_minor'] > 0 ? 'part' : 'open',
        };
    }

    /** In taka. invoiced, due and advance from the ledger; received: money that came for the project at the rate of its day, before fees, less what went back. @return array{invoiced: int, received: int, due: int, advance: int} */
    public static function figures(FreeProject $project): array
    {
        return self::figuresMany([$project])[(string) $project->getKey()];
    }

    /** The same for many projects of one business with two questions. @param iterable<FreeProject> $projects @return array<string, array{invoiced: int, received: int, due: int, advance: int}> by project id */
    public static function figuresMany(iterable $projects): array
    {
        $projects = collect($projects);

        if ($projects->isEmpty()) {
            return [];
        }

        $ids = $projects->map(fn (FreeProject $p) => (string) $p->getKey())->values()->all();
        $books = ClientBooks::balances((string) $projects->first()->business_id, $ids);
        $received = FreeReceiptRow::query()->withoutGlobalScope('business')->standing()->whereIn('project_id', $ids)->groupBy('project_id')->selectRaw('project_id, SUM(value_paisa) AS n')->pluck('n', 'project_id');

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => ['invoiced' => -($books[$id][ClientBooks::INCOME] ?? 0), 'received' => (int) ($received[$id] ?? 0), 'due' => $books[$id][ClientBooks::DUE] ?? 0, 'advance' => -($books[$id][ClientBooks::ADVANCE] ?? 0)]])->all();
    }

    /** Which invoice, not cancelled, a milestone, an hour or a renewal is on. @param list<string> $ids @return array<string, FreeInvoice> by the id of the source */
    public static function of(string $source, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), Str::isUuid(...))));

        if ($ids === []) {
            return [];
        }

        $out = [];
        $lines = FreeInvoiceLine::query()->withoutGlobalScope('business')->where('source', $source)->whereRaw('jsonb_exists_any(source_ids, array['.implode(',', array_fill(0, count($ids), '?')).']::text[])', $ids)
            ->whereHas('invoice', fn ($q) => $q->where('state', '!=', FreeInvoice::CANCELLED))->with(['invoice.voucher', 'invoice.party'])->get();

        foreach ($lines as $line) {
            foreach (array_intersect((array) $line->source_ids, $ids) as $id) {
                $out[$id] = $line->invoice;
            }
        }

        return $out;
    }

    /** Invoices the member may see: of the projects he or she may see, and those without a project. */
    public static function seen(Business $business): Builder
    {
        return FreeInvoice::query()->withoutGlobalScope('business')->where('free_invoices.business_id', $business->getKey())->where(fn ($q) => $q->whereNull('free_invoices.project_id')->orWhereIn('free_invoices.project_id', Projects::seen($business)->select('free_projects.id')));
    }

    public static function dueDay(Business $business, string $day): string
    {
        return CarbonImmutable::parse($day)->addDays((int) FreeSettings::of($business)['invoice_due_days'])->toDateString();
    }

    /** Quantity with 2 places times a price, half up. */
    public static function amount(string $qty, int $price): int
    {
        [$whole, $part] = explode('.', $qty.(str_contains($qty, '.') ? '' : '.')) + [1 => ''];

        return intdiv(((int) $whole * 100 + (int) str_pad(substr($part, 0, 2), 2, '0')) * $price + 50, 100);
    }

    // ------------------------------------------------------------------ parts

    /** @param Closure(FreeInvoice, Business): FreeInvoice $do */
    private static function under(FreeInvoice $invoice, Closure $do): FreeInvoice
    {
        return DB::transaction(function () use ($invoice, $do) {
            ClientBooks::client((string) $invoice->business_id, (string) $invoice->party_id);
            $row = FreeInvoice::query()->withoutGlobalScope('business')->whereKey($invoice->getKey())->with(['party', 'project'])->lockForUpdate()->firstOrFail();

            return $do($row, Business::query()->findOrFail($row->business_id));
        });
    }

    /** The project, locked, when there is one: of this client and open. */
    private static function project(Business $business, Party $party, ?string $id): ?FreeProject
    {
        if ($id === null) {
            return null;
        }

        $project = FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->find($id) ?? throw ClientBooks::no('project', [], 'project_id');
        $project = Projects::lock($project);

        return $project->isOpen() ? $project : throw ClientBooks::no('project_closed', ['project' => $project->name], 'project_id');
    }

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, FreeInvoice $invoice, ?FreeProject $project, array $data, string $userId): void
    {
        $currency = strtoupper((string) $data['currency']);
        isset(Fx::currencies()[$currency]) || throw ClientBooks::no('currency', [], 'currency');
        $before = $invoice->exists ? $invoice->lines()->get()->keyBy(fn (FreeInvoiceLine $l) => (string) $l->getKey()) : collect();
        $lines = array_map(fn (array $l) => self::row($l, $before), array_values($data['lines'] ?? []));
        $lines !== [] || throw ClientBooks::no('lines', [], 'lines');
        count($lines) <= self::MAX_LINES || throw ClientBooks::no('lines_many', ['n' => Display::number(self::MAX_LINES)], 'lines');
        $sum = array_sum(array_column($lines, 'amount_minor'));
        $discount = max(0, (int) ($data['discount_minor'] ?? 0));
        $sum <= self::MOST || throw ClientBooks::no('too_big', [], 'lines');
        $discount <= $sum || throw ClientBooks::no('discount_whole', ['amount' => Fx::show($sum, $currency)], 'discount');
        self::sources($lines, $project, $currency, (string) $invoice->getKey());

        // More off than before needs the person's right, as at a sale; so does the same off a smaller sum.
        if ($discount > (int) $invoice->discount_minor || ($sum < (int) $invoice->subtotal_minor && $discount * (int) $invoice->subtotal_minor > (int) $invoice->discount_minor * $sum)) {
            DiscountLimits::check($business, $userId, $sum, $discount);
        }

        $note = trim((string) ($data['note'] ?? ''));
        $invoice->forceFill(['project_id' => $project?->getKey(), 'currency' => $currency, 'subtotal_minor' => $sum, 'discount_minor' => $discount, 'total_minor' => $sum - $discount, 'language' => in_array($data['language'] ?? null, ['bn', 'en'], true) ? $data['language'] : 'en',
            'show_taka' => $currency !== Fx::TAKA && ! empty($data['show_taka']), 'note' => $note === '' ? null : mb_substr($note, 0, 1000), 'due_on' => $data['due_on'] ?? null])->save();
        $invoice->setRelation('project', $project)->lines()->delete();

        foreach ($lines as $i => $line) {
            (new FreeInvoiceLine)->forceFill(['business_id' => $business->getKey(), 'invoice_id' => $invoice->getKey(), 'no' => $i + 1] + $line)->save();
        }

        // What fell off the draft is free again; what is on it is billed.
        $was = self::ids($before);
        $now = self::ids(collect($lines));

        foreach (['milestone', 'time'] as $kind) {
            self::mark($kind, array_values(array_diff($was[$kind], $now[$kind])), null);
            self::mark($kind, array_values(array_diff($now[$kind], $was[$kind])), (string) $invoice->getKey());
        }

        $invoice->unsetRelation('lines');
    }

    /** One line as it is kept. @param array<string, mixed> $line @param Collection<string, FreeInvoiceLine> $before @return array{words: string, qty: string, price_minor: int, amount_minor: int, source: ?string, source_ids: ?list<string>} */
    private static function row(array $line, Collection $before): array
    {
        $words = trim((string) ($line['words'] ?? ''));
        $qty = (string) ($line['qty'] ?? '1');
        $price = (int) $line['price_minor'];
        $words !== '' || throw ClientBooks::no('words', [], 'lines');
        (preg_match('/^\d{1,5}(\.\d{1,2})?$/', $qty) && (float) $qty > 0) || throw ClientBooks::no('qty', [], 'lines');
        ($price >= 0 && $price <= self::MOST) || throw ClientBooks::no('too_big', [], 'lines');
        $old = $before[(string) ($line['keep'] ?? '')] ?? null;
        [$source, $ids] = $old === null ? [$line['source'] ?? null, (array) ($line['source_ids'] ?? [])] : [$old->source, (array) $old->source_ids];
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $source = $ids !== [] && in_array($source, FreeInvoiceLine::SOURCES, true) ? $source : null;

        return ['words' => mb_substr($words, 0, 300), 'qty' => $qty, 'price_minor' => $price, 'amount_minor' => self::amount($qty, $price), 'source' => $source, 'source_ids' => $source === null ? null : $ids];
    }

    /** Nothing is billed twice, and work of a project only on its own invoice in its own money. @param list<array<string, mixed>> $lines */
    private static function sources(array $lines, ?FreeProject $project, string $currency, string $invoiceId): void
    {
        foreach (self::ids(collect($lines)) as $kind => $ids) {
            if ($ids === []) {
                continue;
            }

            if ($kind !== 'renewal') {
                $project !== null || throw ClientBooks::no('source_project', [], 'project_id');
                $currency === $project->currency || throw ClientBooks::no('source_currency', ['currency' => $project->currency], 'currency');
                $own = DB::table(self::TABLES[$kind])->where('project_id', $project->getKey())->whereIn('id', $ids)->count();
                $own === count($ids) || throw ClientBooks::no('source_gone', [], 'lines');
            }

            foreach (self::of($kind, $ids) as $other) {
                (string) $other->getKey() === $invoiceId || throw ClientBooks::no('source_billed', ['invoice' => $other->label()], 'lines');
            }
        }
    }

    /** @param Collection<array-key, mixed> $lines @return array{milestone: list<string>, time: list<string>, renewal: list<string>} */
    private static function ids(Collection $lines): array
    {
        return collect(FreeInvoiceLine::SOURCES)->mapWithKeys(fn (string $kind) => [$kind => $lines->filter(fn ($l) => $l['source'] === $kind)->flatMap(fn ($l) => (array) $l['source_ids'])->unique()->values()->all()])->all();
    }

    /** @param list<string> $ids */
    private static function mark(string $kind, array $ids, ?string $invoiceId): void
    {
        if ($ids !== []) {
            $kind === 'milestone' ? Milestones::billed($ids, $invoiceId) : Time::billed($ids, $invoiceId);
        }
    }

    private static function gone(FreeInvoice $invoice, ?string $reason = null): void
    {
        $invoice->forceFill(['state' => FreeInvoice::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => blank($reason) ? null : mb_substr((string) $reason, 0, 300)])->save();

        foreach (self::ids($invoice->lines()->get()) as $kind => $ids) {
            $kind === 'renewal' || self::mark($kind, $ids, null);
        }
    }

    private static function audit(Business $business, FreeInvoice $invoice, string $event): void
    {
        Audit::record('service.freelance.invoice.'.$event, $invoice, summary: __('free_invoices.audit.'.$event, ['invoice' => $invoice->number() ?? __('free_invoices.states.draft', [], 'bn'), 'client' => $invoice->party?->name, 'amount' => Fx::showFull($invoice->total_minor, $invoice->currency, 'bn')], 'bn'), business: $business);
    }
}
