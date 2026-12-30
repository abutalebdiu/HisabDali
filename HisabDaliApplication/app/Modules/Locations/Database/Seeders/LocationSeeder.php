<?php

namespace App\Modules\Locations\Database\Seeders;

use App\Models\District;
use App\Models\Division;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;
use App\Modules\Locations\Support\Import\PlaceImports;
use App\Support\Site\Locations;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starting location data (M03.01–M03.04):
 *  - the 8 divisions and 64 districts with Bangla and English names (from
 *    App\Support\Site\Locations, same keys) and their BBS geo codes, nested
 *    as division (2 digits) + district (2 digits), for example ঢাকা জেলা 3026;
 *  - the lists in Database/data (where they come from: SOURCES.md), through the
 *    importer of M03.05 and each only once: 503 upazilas and 13 city corporations,
 *    110 metropolitan thanas, 4,567 unions. An older database gets the codes, the
 *    points and the new places; what an admin changed stays;
 *  - a sample of unions, a pourashava, villages and mahallas of সাভার (ঢাকা),
 *    the pilot upazila, to be checked by hand (OI-26).
 *
 * Running it again changes nothing already there (matched by key, or by
 * parent and normalized Bangla name; a list by its content).
 */
class LocationSeeder extends Seeder
{
    /** Level => file, source, where it comes from. */
    private const LISTS = [
        'upazila' => ['upazilas.csv', 'gazette', 'bangladesh.gov.bd, December 2026; codes and points: BBS and UN OCHA (COD-AB, CC BY-IGO)'],
        'thana' => ['metro_thanas.csv', 'admin', 'Bangladesh Police (police.gov.bd), npm bangladesh-geo 0.8.0, December 2026'],
        'union' => ['unions.csv', 'gazette', 'bangladesh.gov.bd/views/union-list, npm bangladesh-geo 0.8.0, December 2026'],
    ];

    /** BBS division codes. */
    private const DIVISION_CODES = [
        'barishal' => '10', 'chattogram' => '20', 'dhaka' => '30', 'khulna' => '40',
        'mymensingh' => '45', 'rajshahi' => '50', 'rangpur' => '55', 'sylhet' => '60',
    ];

    /** BBS district codes (2 digits, unique in the country). */
    private const DISTRICT_CODES = [
        'barguna' => '04', 'barishal' => '06', 'bhola' => '09', 'jhalokati' => '42', 'patuakhali' => '78', 'pirojpur' => '79',
        'bandarban' => '03', 'brahmanbaria' => '12', 'chandpur' => '13', 'chattogram' => '15', 'cumilla' => '19', 'coxsbazar' => '22',
        'feni' => '30', 'khagrachhari' => '46', 'lakshmipur' => '51', 'noakhali' => '75', 'rangamati' => '84',
        'dhaka' => '26', 'faridpur' => '29', 'gazipur' => '33', 'gopalganj' => '35', 'kishoreganj' => '48', 'madaripur' => '54',
        'manikganj' => '56', 'munshiganj' => '59', 'narayanganj' => '67', 'narsingdi' => '68', 'rajbari' => '82', 'shariatpur' => '86',
        'tangail' => '93',
        'bagerhat' => '01', 'chuadanga' => '18', 'jashore' => '41', 'jhenaidah' => '44', 'khulna' => '47', 'kushtia' => '50',
        'magura' => '55', 'meherpur' => '57', 'narail' => '65', 'satkhira' => '87',
        'jamalpur' => '39', 'mymensingh' => '61', 'netrokona' => '72', 'sherpur' => '89',
        'bogura' => '10', 'joypurhat' => '38', 'naogaon' => '64', 'natore' => '69', 'chapainawabganj' => '70', 'pabna' => '76',
        'rajshahi' => '81', 'sirajganj' => '88',
        'dinajpur' => '27', 'gaibandha' => '32', 'kurigram' => '49', 'lalmonirhat' => '52', 'nilphamari' => '73', 'panchagarh' => '77',
        'rangpur' => '85', 'thakurgaon' => '94',
        'habiganj' => '36', 'moulvibazar' => '58', 'sunamganj' => '90', 'sylhet' => '91',
    ];

    /**
     * Sample under সাভার: union => [type, English, [[kind, Bangla, English], ...]].
     * Names to be checked against the BBS list when it is imported.
     */
    private const SAVAR = [
        'আশুলিয়া' => ['union', 'Ashulia', [['village', 'জামগড়া', 'Jamgora'], ['village', 'নরসিংহপুর', 'Narsinghapur'], ['village', 'বাইপাইল', 'Baipail']]],
        'ভাকুর্তা' => ['union', 'Bhakurta', [['village', 'ভাকুর্তা', 'Bhakurta'], ['village', 'মোগরাকান্দা', 'Mograkanda'], ['village', 'চাপরা', 'Chapra']]],
        'বিরুলিয়া' => ['union', 'Birulia', [['village', 'বিরুলিয়া', 'Birulia'], ['village', 'আকরান', 'Akran']]],
        'আমিনবাজার' => ['union', 'Aminbazar', []],
        'বনগাঁও' => ['union', 'Banagram', []],
        'ধামসোনা' => ['union', 'Dhamsona', []],
        'কাউন্দিয়া' => ['union', 'Kaundia', []],
        'পাথালিয়া' => ['union', 'Pathalia', []],
        'শিমুলিয়া' => ['union', 'Shimulia', []],
        'তেঁতুলঝোড়া' => ['union', 'Tetuljhora', []],
        'ইয়ারপুর' => ['union', 'Yearpur', []],
        'সাভার' => ['union', 'Savar', []],
        'সাভার পৌরসভা' => ['pourashava', 'Savar Pourashava', [['mahalla', 'রাজাশন', 'Rajashon'], ['mahalla', 'তালবাগ', 'Talbag'], ['mahalla', 'ব্যাংক টাউন', 'Bank Town']]],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $start = '2000-01-01';
            $divisions = [];

            foreach (Locations::divisions() as $key => $names) {
                $divisions[$key] = Division::query()->firstOrCreate(['key' => $key], [
                    'name_bn' => $names['bn'],
                    'name_en' => $names['en'],
                    'geo_code' => self::DIVISION_CODES[$key],
                    'valid_from' => $start,
                ]);
            }

            foreach (Locations::districts() as $key => $d) {
                District::query()->firstOrCreate(['key' => $key], [
                    'division_id' => $divisions[$d['division']]->id,
                    'name_bn' => $d['bn'],
                    'name_en' => $d['en'],
                    'geo_code' => self::DIVISION_CODES[$d['division']].self::DISTRICT_CODES[$key],
                    'valid_from' => $start,
                ]);
            }

            foreach (self::LISTS as $level => [$file, $source, $note]) {
                PlaceImports::ship(__DIR__.'/../data/'.$file, $level, $source, $note);
            }

            // The sample below, once: what an admin renamed or retired since does not come back.
            if (Village::query()->exists()) {
                return;
            }

            $savar = Upazila::findByDistrictKey('dhaka', 'সাভার');

            if ($savar === null) {
                return;
            }

            foreach (self::SAVAR as $bn => [$type, $en, $villages]) {
                $union = Union::query()->firstOrCreate(
                    ['upazila_id' => $savar->id, 'type' => $type, 'name_key' => Union::nameKey($bn)],
                    ['name_bn' => $bn, 'name_en' => $en, 'valid_from' => $start],
                );

                foreach ($villages as [$kind, $vbn, $ven]) {
                    Village::query()->firstOrCreate(
                        ['union_id' => $union->id, 'type' => $kind, 'name_key' => Village::nameKey($vbn)],
                        ['name_bn' => $vbn, 'name_en' => $ven, 'valid_from' => $start],
                    );
                }
            }
        });
    }
}
