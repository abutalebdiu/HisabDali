<?php

namespace App\Modules\ColdLots\Support;

use App\Models\Business;
use App\Modules\ColdRooms\Support\ColdException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M61.02 The farmers of a cold storage: people of M10. Two farmers often have the same name, so a new name that is there already is asked about, never put on somebody else's sacks. Added by hand (batch 37). */
final class Farmers
{
    /** Chosen, or a new name. @param array<string, mixed> $data party_id or party_name @throws ColdException party, party_same */
    public static function of(Business $b, array $data): Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? $mine->find($data['party_id']) : null;
            $party ?? throw new ColdException('party', [], 'party_id');
        } else {
            $name = mb_substr(trim((string) ($data['party_name'] ?? '')), 0, 100);
            mb_strlen($name) >= 2 || throw new ColdException('party', [], 'party_id');
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['cold.farmer:'.$b->getKey()]);
            $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists() && throw new ColdException('party_same', ['name' => $name], 'party_name');
            $party = new Party(['name' => $name]);
            $party->forceFill(['business_id' => $b->getKey()])->save();
            Audit::record('core.party.party.created', $party, summary: (string) __('cold_lots.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'cold_lots'], business: $b);
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'customer');

        return $party;
    }

    /** People to choose from; the last digits of a number only for who may see people. @return array<string, string> */
    public static function options(): array
    {
        $digits = Access::allows('core.party.party.view');

        return Party::query()->pickable()->orderBy('name')->limit(1000)->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($digits && $p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }

    /** Only those who have sacks here, by name. @return array<string, string> */
    public static function withSacks(Business $b): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', DB::table('cold_lots')->where('business_id', $b->getKey())->whereNull('undone_at')->select('party_id'))->orderBy('name')->pluck('name', 'id')->all();
    }
}
