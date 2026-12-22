<?php

namespace App\Modules\Agents\Support;

use App\Modules\Agents\Models\AgentPaper;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Security\SensitiveData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M19.05, M19.06 The private pictures of agents: photo and NID, and the
 * goods at the door when the buyer had no code. Each is drawn again as a
 * smaller JPEG (what was hidden in the file is gone) and encrypted before it
 * touches the private disk. There is no public address; the controllers check
 * who asks. Added by hand (batch 17).
 */
final class AgentPapers
{
    /** In place of the one of the same kind; the old file goes when the step is kept. Inside a transaction. */
    public static function put(DeliveryAgent $agent, string $kind, UploadedFile $file): void
    {
        $path = self::store($file, 'platform/agents/'.$agent->getKey(), 'papers.'.$kind);
        $paper = AgentPaper::query()->where('delivery_agent_id', $agent->getKey())->where('kind', $kind)->first() ?? new AgentPaper;
        $old = $paper->file_path;
        $paper->forceFill(['delivery_agent_id' => $agent->getKey(), 'kind' => $kind, 'file_path' => $path, 'mime' => 'image/jpeg', 'created_at' => now()])->save();

        if ($old !== null) {
            DB::afterCommit(fn () => self::disk()->delete($old));
        }
    }

    /** @return string the path @throws AgentException photo */
    public static function store(UploadedFile $file, string $folder, string $field = 'photo'): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) AgentSettings::get('photo_side'));
        $path = $folder.'/'.Str::uuid7().'.enc';

        if ($small === null || ! self::disk()->put($path, SensitiveData::encrypt($small))) {
            throw new AgentException('photo', [], $field);
        }

        return $path;
    }

    public static function show(?string $path): Response
    {
        abort_if($path === null || ! self::disk()->exists($path), 404);

        return response(SensitiveData::decrypt((string) self::disk()->get($path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="picture.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public static function remove(?string $path): void
    {
        $path === null || self::disk()->delete($path);
    }

    /** Every picture of a person whose account is deleted. */
    public static function forget(DeliveryAgent $agent): void
    {
        $paths = $agent->papers()->pluck('file_path')->all();
        $agent->papers()->delete();
        DB::afterCommit(fn () => self::disk()->delete($paths));
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }
}
