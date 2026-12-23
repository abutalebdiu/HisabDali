<?php

namespace App\Modules\FreeInvoices\Controllers;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** M47.02 What the pages of invoices and money share: the business, what the member may see, and a refusal in words at its box. Added by hand (batch 29). */
trait ForClients
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function id(mixed $id): string
    {
        return is_string($id) && Str::isUuid($id) ? strtolower($id) : (string) Str::uuid();
    }

    private static function invoice(string $id): FreeInvoice
    {
        return Invoices::seen(self::business())->with(['party', 'project.operation', 'voucher', 'lines', 'creator:id,name'])->findOrFail(self::id($id));
    }

    private static function receipt(string $id): FreeReceipt
    {
        return Receipts::seen(self::business())->with(['party', 'project', 'account', 'voucher', 'creator:id,name', 'rows.invoice.voucher', 'rows.lot.voucher', 'rows.project'])->findOrFail(self::id($id));
    }

    /** The client of the address, or null. */
    private static function client(mixed $id): ?Party
    {
        return blank($id) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', self::business()->getKey())->find(self::id($id));
    }

    /** A project the member may see, or null. */
    private static function projectOf(mixed $id): ?FreeProject
    {
        return blank($id) ? null : Projects::seen(self::business())->with(['party', 'operation'])->find(self::id($id));
    }

    /** The last rate written, to look at: it is not filled in by itself on another day. @return array{rate: string, day: string}|null */
    private static function rate(string $currency): ?array
    {
        $last = $currency === Fx::TAKA ? null : Rates::last(self::business(), $currency);

        return $last === null ? null : ['rate' => $last['rate'], 'day' => Display::date(CarbonImmutable::parse($last['day']))];
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, array $boxes = []): RedirectResponse
    {
        try {
            return $do();
        } catch (FreeException|VoucherException|PostingException|SalesException $e) {
            $words = $e instanceof FreeException || $e instanceof SalesException ? $e->userMessage() : (string) Vouchers::message($e);
            $at = match (true) {
                $e instanceof FreeException => $e->field,
                // The discount above the person's right (DiscountLimits).
                $e instanceof SalesException => 'discount',
                $e instanceof VoucherException => ['voucher_date' => 'day'][$e->field() ?? ''] ?? $e->field() ?? 'form',
                default => 'form',
            };

            return back()->withInput()->withErrors([$boxes[$at] ?? $at => $words])->with('error', $words);
        }
    }
}
