<?php

namespace App\Modules\AdWriter\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatMessage;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdWriter\Models\AdAiDraft;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Privacy\Support\Age;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M80.17 "উত্তর লিখে দাও": a proposal for the poster's next message in a
 * talk about the ad. The AI gets the public facts of the ad and the last few
 * messages, masked; what it writes only fills the box, the poster reads and
 * sends it. AdWords takes out promises, other prices, places to meet and
 * money in advance. Added by hand (batch 48).
 */
final class AdReplies
{
    /** Why the AI cannot be asked in this talk (lang ad_writer.no_ai.*), or null. */
    public static function whyNot(AdChat $chat, User $user): ?string
    {
        return match (true) {
            ! AdWriterSettings::on(AdWriterSettings::REPLY) => 'off',
            Age::why($user) !== null => Age::why($user),
            // While it is being changed nobody has looked at its words.
            ! in_array($chat->ad?->state, [Ad::LIVE, Ad::SOLD, Ad::EXPIRED, Ad::CLOSED], true) || $chat->sideOf($user) !== AdChat::POSTER || AdChats::whyNotWrite($chat, AdChat::POSTER) !== null => 'shut',
            self::asked($chat) === null => 'no_question',
            // Nothing of somebody under 18, or of an age nobody asked about, goes to the AI, whoever presses.
            Age::whyId($chat->buyer_id) !== null => 'other_minor',
            ! Consents::allowsAi($user) => 'consent',
            AdPayers::choices($user, AdWriterSettings::REPLY) === [] => 'nobody_pays',
            default => null,
        };
    }

    /** @throws AdWriterException */
    public static function ask(AdChat $chat, User $user, ?string $payer, string $formKey): AdAiDraft
    {
        if (($why = self::whyNot($chat, $user)) !== null) {
            throw new AdWriterException($why);
        }

        $pays = AdPayers::pick($user, $payer);

        [$draft, $new] = DB::transaction(function () use ($chat, $user, $pays, $formKey) {
            $row = AdChats::lock($chat);
            $old = AdAiDraft::query()->where('user_id', $user->getKey())->where('form_key', $formKey)->first()
                ?? AdAiDraft::query()->where('ad_chat_id', $row->getKey())->where('state', AdAiDraft::WAITING)->where('created_at', '>', now()->subMinutes(2))->first();

            if ($old !== null) {
                return [$old, false];
            }

            $draft = new AdAiDraft;
            $draft->forceFill(['ad_id' => $row->ad_id, 'ad_chat_id' => $row->getKey(), 'user_id' => $user->getKey(), 'business_id' => $pays?->getKey(), 'kind' => AdAiDraft::REPLY, 'form_key' => $formKey])->save();

            return [$draft, true];
        });

        if (! $new) {
            return $draft;
        }

        $answer = ['state' => AdAiDraft::FAILED, 'error' => 'failed'];

        try {
            $public = self::facts($chat->ad);
            $result = AdPayers::ask($pays, $user, AdWriterSettings::REPLY, [
                'text' => (string) self::asked($chat)?->words(), 'facts' => $public,
                'messages' => self::lines($chat)->map(fn (AdChatMessage $m) => "\n".($m->side === AdChat::POSTER ? 'বিক্রেতা' : 'ক্রেতা').': '.self::line($m->words()))->all(),
            ], ['json' => true, 'required_keys' => ['reply'], 'client_request_id' => $formKey,
                'names' => array_values(array_filter([$chat->nameOf(AdChat::BUYER), $chat->nameOf(AdChat::POSTER)]))]);
            $text = $result->ok ? AdWords::ofReply(is_string($result->json['reply'] ?? null) ? $result->json['reply'] : '', $public, (int) AdWriterSettings::get('reply_max')) : '';
            $answer = ['ai_call_id' => $result->callId] + match (true) {
                ! $result->ok => ['state' => AdAiDraft::FAILED, 'error' => mb_substr((string) $result->error, 0, 40)],
                $text === '' => ['state' => AdAiDraft::FAILED, 'error' => 'nothing'],
                default => ['state' => AdAiDraft::PROPOSED, 'proposed' => ['reply' => $text]],
            };
        } catch (Throwable $e) {
            report($e);
        }

        $draft->forceFill($answer)->save();

        return $draft;
    }

    /** The poster sent a message: was it the one that was proposed? */
    public static function sent(AdChat $chat, User $user, string $body): void
    {
        $draft = AdAiDraft::query()->where('ad_chat_id', $chat->getKey())->where('user_id', $user->getKey())->where('state', AdAiDraft::PROPOSED)->orderByDesc('created_at')->first();
        $draft?->forceFill(['state' => AdWords::isStill((string) ($draft->proposed['reply'] ?? ''), $body) ? AdAiDraft::KEPT : AdAiDraft::DROPPED, 'kept' => ['reply' => trim($body) === ($draft->proposed['reply'] ?? '')]])->save();
    }

    // -------------------------------------------------------------- inside

    /** The last thing the other one wrote, when the poster has not answered since. */
    private static function asked(AdChat $chat): ?AdChatMessage
    {
        $last = $chat->messages()->reorder()->where('auto', false)->orderByDesc('message_no')->first();

        return $last?->side === AdChat::BUYER && $last->what === AdChatMessage::TEXT && filled($last->words()) ? $last : null;
    }

    /** @return Collection<int, AdChatMessage> oldest first */
    private static function lines(AdChat $chat): Collection
    {
        return $chat->messages()->reorder()->where('what', AdChatMessage::TEXT)->orderByDesc('message_no')->limit((int) AdWriterSettings::get('messages'))->get()->reverse()->values();
    }

    /** One message on one line, without square brackets: nobody writes a line that looks like the other one's, or a sign that stands for a hidden name. */
    private static function line(string $words): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']'], ' ', $words))), 0, 300);
    }

    /** Only what everybody can read on the page of the ad; never a name, a number or how the person can be reached. */
    private static function facts(Ad $ad): string
    {
        return implode("\n", array_filter([
            'জিনিস: '.$ad->title, $ad->conditionLabel('bn') === null ? null : 'অবস্থা: '.$ad->conditionLabel('bn'),
            $ad->priceLabel() === null ? null : 'দাম: '.$ad->priceLabel().($ad->negotiable ? ' (আলোচনা করা যাবে)' : ' (একদাম)'),
            'এলাকা: '.$ad->placeLabel(), 'এখন: '.($ad->state === Ad::SOLD ? 'বিক্রি হয়ে গেছে' : ($ad->reserved_at !== null ? 'আরেকজনের জন্য রাখা আছে' : ($ad->isLive() ? 'আছে' : 'বিজ্ঞাপন এখন চালু নেই'))),
            ...array_map(fn (array $f) => $f['label'].': '.$f['value'], $ad->facts()), 'বর্ণনা: '.$ad->description,
        ]));
    }
}
