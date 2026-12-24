<?php

namespace App\Modules\FreeProjects\Support;

use App\Models\Business;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M47.01 Clients of a freelancer: people and companies of M10 with the role
 * customer, and beside them free_clients (only this class writes it). No
 * second table of people. Added by hand (batch 29).
 */
final class Clients
{
    /** What of a client is written in free_clients. */
    private const OWN = ['email', 'country', 'currency', 'phone', 'bill_address', 'tax_no', 'paper_lang', 'notes'];

    /** Clients of the business: customers of M10 with a project here or with a row of free_clients. */
    public static function query(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('parties.business_id', $business->getKey())->where('parties.status', Party::ACTIVE)
            ->where(fn (Builder $q) => $q->whereIn('parties.id', FreeClient::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('party_id'))
                ->orWhereIn('parties.id', FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('party_id')));
    }

    /** Batch 30: those the signed in member may see: with the setting own_projects only the clients of the own projects, as nobody else's phone, e-mail or tax number is needed for the work. */
    public static function seen(Business $business): Builder
    {
        return self::query($business)->when(Projects::limited($business), fn (Builder $q) => $q->whereIn('parties.id', Projects::seen($business)->select('free_projects.party_id')));
    }

    /** For a picker: every customer of M10, clients of projects among them. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('status', Party::ACTIVE)->whereHas('roles', fn ($r) => $r->where('role_key', 'customer')))->when($keep, fn ($k) => $k->orWhere('id', $keep)))
            ->orderBy('name')->limit(1000)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /**
     * One picked (party_id), one with this mobile or name, or a new one. A mobile or a name that is there already is asked about once.
     *
     * @param  array<string, mixed>  $data  party_id, or client_name, client_mobile, same_person, and for a new one email, country, currency, phone, …
     *
     * @throws FreeException client, same_person
     */
    public static function find(Business $business, array $data): Party
    {
        $id = (string) $business->getKey();
        $find = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $id);

        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? $find()->find($data['party_id']) : null;
            $party ?? throw new FreeException('client', [], 'party_id');
            CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

            return $party;
        }

        [$name, $mobile] = [trim((string) ($data['client_name'] ?? '')), $data['client_mobile'] ?? null];

        if (mb_strlen($name) < 2) {
            throw new FreeException('client', [], 'client_name');
        }

        // Two forms with the same new client at once make one party.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['freelance.client:'.$id]);
        $party = filled($mobile) ? $find()->where('status', Party::ACTIVE)->where('mobile', $mobile)->first() : null;
        $asked = $party !== null && self::flat((string) $party->name) !== self::flat($name);

        if ($party === null && blank($mobile)) {
            // Clients abroad have no mobile here: the name is all there is to know them by.
            $party = $find()->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orderBy('created_at')->first();
            $asked = $party !== null;
        }

        if ($asked && ! ($data['same_person'] ?? false)) {
            throw new FreeException('same_person', ['name' => $party->name], 'same_person');
        }

        if ($party === null) {
            $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile]);
            $party->forceFill(['business_id' => $id])->save();
            Audit::record('core.party.party.created', $party, summary: __('free_projects.audit.client', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            self::write($party, $data);
        } elseif (! FreeClient::of($party)->exists) {
            self::write($party, $data);
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    /**
     * The page of a client: name and mobile of M10, the rest here.
     *
     * @param  array<string, mixed>  $data  client_name, client_mobile, email, country, currency, phone, bill_address, tax_no, paper_lang, notes
     *
     * @throws FreeException mobile_taken
     */
    public static function save(Party $party, array $data): FreeClient
    {
        return DB::transaction(function () use ($party, $data) {
            $row = Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->firstOrFail();
            $mobile = $data['client_mobile'] ?? null;

            if (filled($mobile) && ($other = Party::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('status', Party::ACTIVE)->where('mobile', $mobile)->whereKeyNot($row->getKey())->first()) !== null) {
                throw new FreeException('mobile_taken', ['name' => $other->name], 'client_mobile');
            }

            $old = ['name' => $row->name];
            $row->fill(['name' => mb_substr((string) $data['client_name'], 0, 100), 'mobile' => $mobile])->save();
            $client = self::write($row, $data);
            // Which boxes were changed, never what stands in them: address, phone and e-mail are private.
            Audit::record('service.freelance.client.updated', $row, summary: __('free_projects.audit.client_changed', ['name' => $row->name], 'bn'), changes: Audit::compare($old, ['name' => $row->name]), business: (string) $row->business_id);
            $party->setRawAttributes($row->getAttributes(), true);

            return $client;
        });
    }

    /** An account is deleted: what is known of the clients of its closed agencies goes, and the words about work; the sums stay in the books. Own hours in agencies of others stay without the name. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('free_clients')->whereIn('business_id', $closed)->update(array_fill_keys(['email', 'country', 'phone', 'bill_address', 'tax_no', 'notes'], null) + ['updated_at' => now()]);
        DB::table('free_projects')->whereIn('business_id', $closed)->update(['notes' => null, 'updated_at' => now()]);
        DB::table('free_times')->whereIn('business_id', $closed)->update(['words' => null, 'person_name' => '-', 'updated_at' => now()]);
        $members = DB::table('memberships')->where('user_id', $userId)->select('id');
        DB::table('free_times')->whereIn('membership_id', $members)->update(['person_name' => '-', 'updated_at' => now()]);
        DB::table('free_clocks')->whereIn('membership_id', $members)->delete();
    }

    /** @param array<string, mixed> $data */
    private static function write(Party $party, array $data): FreeClient
    {
        $client = FreeClient::of($party);

        foreach (self::OWN as $key) {
            array_key_exists($key, $data) && $client->setAttribute($key, filled($data[$key]) ? $data[$key] : null);
        }

        isset(Fx::currencies()[$client->currency]) || $client->currency = Fx::TAKA;
        $client->save();

        return $client;
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.\-]+/u', '', $name));
    }
}
