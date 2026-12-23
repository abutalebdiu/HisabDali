<?php

namespace App\Modules\QrMessages\Tests;

use App\Http\Middleware\AdminAccess;
use App\Models\Business;
use App\Models\User;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Tests\QrTestSetup;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Support\QrMessagePhotos;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** A business with a code that takes messages, a stranger who scans it, and short ways. Added by hand (batch 23). */
trait QrMessageTestSetup
{
    use QrTestSetup;

    private User $owner;

    private Business $business;

    private QrCode $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        QrSettings::fake(null);
        QrMessageSettings::fake();
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner();
        $this->switchOn($this->business);
        $this->code = QrCodes::messages($this->codeFor($this->business, $this->makeAsset($this->business, 'মাল টানার পিকআপ', 'vehicle')), true);
    }

    protected function tearDown(): void
    {
        QrMessageSettings::fake(null);
        $this->travelBack();
        parent::tearDown();
    }

    /** Somebody at the roadside: signed out, or another person with an account; from this network. */
    private function stranger(?User $user = null, string $ip = '203.0.113.7'): static
    {
        auth()->guard('web')->logout();
        CurrentBusiness::clear();
        $this->flushSession();
        $user === null || $this->actingAs($user, 'web');

        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function asOwner(): static
    {
        return $this->asMember($this->owner);
    }

    private function asMember(User $user): static
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->actingAs($user, 'web')->withSession([CurrentBusiness::SESSION_KEY => $this->business->id]);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->business);

        return $this;
    }

    /** HisabDali's admin again, after somebody else in the same test. */
    private function asAdmin(User $admin): static
    {
        $this->freshAccess();

        return $this->actingAs($admin, 'admin')->withSession([AdminAccess::SIGNED_IN_AT => time(), AdminAccess::MFA_AT => time(), AdminAccess::LAST_SEEN => time()]);
    }

    /** @param array<string, mixed> $over */
    private function send(array $over = [], ?QrCode $code = null): TestResponse
    {
        return $this->post(route('qr.write.send', ($code ?? $this->code)->token), $over + ['topic' => 'complaint', 'body' => 'খুব জোরে চালাচ্ছিল', 'link' => QrMessages::newLink()]);
    }

    /** A message that went, with its private link. @return array{0: QrMessage, 1: string} */
    private function sent(array $over = [], ?User $user = null, string $ip = '203.0.113.7', ?QrCode $code = null): array
    {
        $over += ['link' => QrMessages::newLink()];
        $this->stranger($user, $ip)->send($over, $code)->assertSessionHasNoErrors()->assertRedirect(route('qr.talk', $over['link']));

        return [QrMessages::byLink($over['link']), $over['link']];
    }

    private function files(): int
    {
        return count(QrMessagePhotos::disk()->allFiles('platform/qr_messages'));
    }

    private function heard(User $user, string $type = 'qr.message'): int
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->count();
    }
}
