<?php

namespace App\Modules\FarmCases\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmKnowledge\Tests\KnowledgeTestSetup;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** M27.01, M27.04 A farm with advice on (M27), crops, and the offline AI. Added by hand (batch 25). */
trait FarmAdviceTestSetup
{
    use AiTestSetup;
    use KnowledgeTestSetup;

    private Business $farm;

    private User $farmer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->aiSetUp();
        $this->seed([UnitSeeder::class, EntityTypeSeeder::class, AssetTypeSeeder::class, CropSeeder::class]);
        CaseSettings::fake(['open' => 1]);
        ['user' => $this->farmer, 'business' => $this->farm] = $this->signInOwner('farm');
        $this->adviceOn($this->farm);
    }

    protected function tearDown(): void
    {
        CaseSettings::fake(null);
        $this->aiTearDown();
        $this->travelBack();
        parent::tearDown();
    }

    protected function adviceOn(Business $business): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M27'], ['enabled' => true]);
        ModuleSwitch::flush();
    }

    /** The AI looks at pictures of this farm: switch of the admin, module, consent. */
    protected function aiLooks(): void
    {
        AiSettings::fake(['features' => ['crop_photo' => true]]);
        $this->enableAi($this->farm);
        $this->consentAi($this->farmer);
    }

    protected function asFarmer(): void
    {
        auth('admin')->logout();
        $this->freshAccess();
        $this->actingAs($this->farmer, 'web')->withSession([CurrentBusiness::SESSION_KEY => $this->farm->getKey()]);
        $this->openBusinessAs($this->farmer, $this->farm);
    }

    protected function cycle(): Operation
    {
        $plot = AssetRegister::create('land', ['name' => 'উত্তরের জমি', 'ownership' => 'own', 'area_value' => 33, 'area_unit' => 'decimal'], [], $this->farm);
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->farm->getKey(), 'operation_type' => 'crop_cycle', 'code' => 'CC-T-0001', 'title' => 'বোরো ধান, উত্তরের জমি', 'status' => 'active', 'starts_on' => now('Asia/Dhaka')->subDays(40)->toDateString(),
            'asset_id' => $plot->getKey(), 'crop_id' => $this->crop()->getKey(), 'area_value' => 33, 'area_unit' => 'decimal', 'area_dec' => 33, 'created_by' => $this->farmer->getKey(),
        ])->save();

        return $cycle;
    }

    protected function plot(Operation $cycle): Asset
    {
        return Asset::query()->withoutGlobalScope('business')->findOrFail($cycle->asset_id);
    }

    protected function picture(string $name = 'leaf.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 500, 400);
    }

    /** @return array<string, mixed> */
    protected function lookForm(array $with = []): array
    {
        return array_replace(['photos' => [$this->picture()], 'plant' => 'crop:'.$this->crop()->getKey(), 'plant_part' => 'leaf', 'began_days' => '৩', 'words' => 'নিচের পাতা আগে', 'ask' => '1', 'notice' => '1', 'form_key' => (string) Str::uuid()], $with);
    }

    /** @return array<string, mixed> */
    protected function caseForm(array $with = []): array
    {
        return array_replace(['plant' => 'crop:'.$this->crop()->getKey(), 'plant_part' => 'leaf', 'began_days' => '৫', 'question' => 'ধানের পাতায় বাদামি দাগ বাড়ছে, কী করব?', 'tried' => 'কিছু দিইনি', 'form_key' => (string) Str::uuid()], $with);
    }

    protected function keptFiles(string $folder): int
    {
        return count(PlantPictures::disk()->allFiles('businesses/'.$this->farm->getKey().'/'.$folder));
    }

    protected function heard(User $user, string $type): int
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->count();
    }
}
