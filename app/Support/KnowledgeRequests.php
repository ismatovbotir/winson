<?php

namespace App\Support;

use App\Models\BotKnowledge;
use App\Models\BotKnowledgeRequest;
use App\Models\Product;
use App\Models\TelegramClient;
use App\Models\TelegramConversation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Missing setting" log: when the AI can't find a guide it emits
 * [[request: RU title | UZ title | model]]. Each one is saved and attached to a
 * DRAFT guide (inactive, kind guide) — reused when the title matches, so repeat
 * questions pile up on one draft and admins see what clients need most.
 */
class KnowledgeRequests
{
    public const DRAFT_CONTENT_UZ = "[TO'LDIRING: sozlash bosqichlari. Shtrix-kodlarni shu modelning Winson qo'llanmasidan oling, rasmlarini tartib bilan yuklang, modellarni belgilang va faollashtiring.]";

    public const DRAFT_CONTENT_RU = '[ЗАПОЛНИТЕ: шаги настройки. Штрих-коды возьмите из руководства Winson для этой модели, загрузите их изображения по порядку, отметьте модели и опубликуйте.]';

    /** @param  list<array{ru: string, uz: string, model: ?string}>  $requests */
    public static function record(TelegramClient $client, ?TelegramConversation $conversation, string $question, array $requests, string $language): void
    {
        if (! $client->exists) {
            return; // admin test chat
        }

        foreach (array_slice($requests, 0, 2) as $r) {
            DB::transaction(function () use ($client, $conversation, $question, $r, $language) {
                $product = self::matchProduct($r['model']);
                $draft = self::draftFor($r['ru'], $r['uz'], $question);
                if ($product && ! $draft->applies_to_all) {
                    $draft->products()->syncWithoutDetaching([$product->id]);
                }

                // One open request per client per draft: a repeat just refreshes it.
                $existing = BotKnowledgeRequest::where('telegram_client_id', $client->id)
                    ->where('bot_knowledge_id', $draft->id)->where('status', 'open')->first();
                $data = [
                    'telegram_conversation_id' => $conversation?->id,
                    'product_id' => $product?->id,
                    'model' => $r['model'] ? Str::limit($r['model'], 100, '') : null,
                    'question' => Str::limit($question, 2000),
                    'language' => $language,
                ];
                $existing
                    ? $existing->update($data)
                    : BotKnowledgeRequest::create($data + ['telegram_client_id' => $client->id, 'bot_knowledge_id' => $draft->id]);
            });
        }
    }

    /** Unpublished guides (client drafts + seeded templates), so the AI reuses the exact wording. */
    public static function openDraftTitles(): array
    {
        return BotKnowledge::where('kind', 'guide')->where('is_active', false)
            ->withCount(['requests' => fn ($q) => $q->where('status', 'open')])
            ->orderByDesc('requests_count')->orderByDesc('id')->limit(40)->pluck('title_ru')->all();
    }

    private static function draftFor(string $ru, string $uz, string $question): BotKnowledge
    {
        $ru = Str::limit(trim($ru), 180, '');
        // Compared in PHP: SQLite's LOWER() doesn't fold Cyrillic.
        $norm = fn (string $t) => preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(trim($t)));
        $existing = BotKnowledge::where('kind', 'guide')->orderBy('is_active')->orderBy('id')->get(['id', 'title_ru', 'is_active', 'applies_to_all'])
            ->first(fn (BotKnowledge $k) => $norm($k->title_ru) === $norm($ru));
        $existing = $existing ? BotKnowledge::find($existing->id) : null;
        if ($existing) {
            return $existing;
        }

        return BotKnowledge::create([
            'kind' => 'guide',
            'title_ru' => $ru,
            'title_uz' => Str::limit(trim($uz) ?: $ru, 180, ''),
            'content_uz' => self::DRAFT_CONTENT_UZ,
            'content_ru' => self::DRAFT_CONTENT_RU,
            'keywords' => Str::limit($question, 300, ''),
            'applies_to_all' => false,
            'is_active' => false,
            'sort_order' => 500,
        ]);
    }

    public static function matchProduct(?string $model): ?Product
    {
        $model = trim((string) $model);
        if ($model === '' || mb_strlen($model) < 3) {
            return null;
        }
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($model));

        return Product::all(['id', 'slug', 'name_uz', 'name_ru'])->first(function (Product $p) use ($key) {
            foreach ([$p->slug, $p->name_uz, $p->name_ru] as $v) {
                $v = preg_replace('/[^a-z0-9]/', '', strtolower((string) $v));
                $short = preg_replace('/^winson/', '', $v);
                if ($key !== '' && (($v !== '' && str_contains($v, $key)) || (strlen($short) >= 4 && str_contains($key, $short)))) {
                    return true;
                }
            }

            return false;
        });
    }
}
