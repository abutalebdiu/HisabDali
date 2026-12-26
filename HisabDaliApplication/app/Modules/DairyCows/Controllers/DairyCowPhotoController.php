<?php

namespace App\Modules\DairyCows\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DairyCows\Models\DairyCowPhoto;
use App\Modules\DairyCows\Support\CowPhotos;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** M58.01 Up to six pictures of a cow. The cover is shown by the route of the animal itself. Added by hand (batch 35). */
class DairyCowPhotoController extends Controller
{
    use RefusesDairy;

    /** Route names of the farm: a fattening farm has its own (FatCattle's FatPhotoController, batch 36). */
    protected const HOME = 'panel.dairy_cows';

    public function store(Request $request, string $cow): RedirectResponse
    {
        $unit = $this->cow($cow);
        $request->validate(['photos' => ['required', 'array', 'max:'.(int) DairySettings::get('photos')], 'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) LivestockSettings::get('photo_kb')]], [], ['photos' => __('dairy_cows.fields.photos'), 'photos.*' => __('dairy_cows.fields.photo')]);

        return $this->doing(function () use ($request, $unit) {
            CowPhotos::add($unit, array_values($request->file('photos')), (string) $request->user()->getKey());

            return $this->done($unit, 'photos');
        });
    }

    public function show(string $cow, string $photo): Response
    {
        return CowPhotos::show($this->photo($this->cow($cow), $photo));
    }

    public function first(string $cow, string $photo): RedirectResponse
    {
        $unit = $this->cow($cow);
        CowPhotos::first($unit, $this->photo($unit, $photo));

        return $this->done($unit, 'photos');
    }

    /** "photo" names one of the others; without it the cover goes. */
    public function remove(Request $request, string $cow): RedirectResponse
    {
        $unit = $this->cow($cow);
        $id = $request->input('photo');
        CowPhotos::remove($unit, filled($id) ? $this->photo($unit, is_string($id) ? $id : '') : null);

        return $this->done($unit, 'photo_gone');
    }

    private function done(LivestockUnit $cow, string $words): RedirectResponse
    {
        Audit::record('agri.livestock.unit.photos', $cow, summary: (string) __('dairy_cows.audit.photos', ['who' => $cow->label()], 'bn'), business: (string) $cow->business_id);

        return redirect()->to(route(static::HOME.'.show', $cow).'#photos')->with('success', __('dairy_cows.done.'.$words));
    }

    private function cow(string $id): LivestockUnit
    {
        return Cows::find(CurrentBusiness::get(), $id);
    }

    private function photo(LivestockUnit $cow, string $id): DairyCowPhoto
    {
        abort_unless(Str::isUuid($id), 404);

        return DairyCowPhoto::query()->where('livestock_unit_id', $cow->getKey())->findOrFail($id);
    }
}
