<?php

namespace App\Support;

use App\Models\BotKnowledge;
use App\Models\Category;
use App\Models\Product;
use App\Models\TelegramClient;
use App\Models\TelegramConversation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * The bot's AI assistant: answers ONLY questions about barcode scanners,
 * data collection terminals and related equipment, in the client's language,
 * as plain text, grounded in the real catalog (site search per question).
 * Provider: any OpenAI-compatible chat API (config('services.ai')).
 */
class AiAssistant
{
    public function __construct(private SiteSearch $search) {}

    public static function configured(): bool
    {
        return config('services.ai.base_url') && config('services.ai.model');
    }

    /** Returns the reply text, or null if the AI is unavailable (caller sends a fallback). */
    public function answer(TelegramClient $client, string $question, ?TelegramConversation $conversation = null): ?AiReply
    {
        if (! self::configured()) {
            return null;
        }

        // Context = this conversation only (each conversation starts fresh)…
        $history = ($conversation ? $conversation->messages() : $client->messages())->reorder()->latest('id')->take(12)->get()->reverse()
            ->map(fn ($m) => ['role' => $m->role === 'assistant' ? 'assistant' : 'user', 'content' => Str::limit($m->text, 1500)])
            ->values()->all();

        // Reply in the client's language: their last message, else their earlier
        // messages (short texts like "ok" / a model number say nothing), else /lang.
        $language = self::detectLanguage($question);
        foreach (array_reverse($history) as $m) {
            $language ??= $m['role'] === 'user' ? self::detectLanguage($m['content']) : null;
        }
        $language ??= $client->lang === 'ru' ? 'ru' : 'uz_latn';
        $locale = self::localeFor($language);

        // …plus what we learned last time, so returning clients aren't asked everything again.
        $previous = $client->conversations()->whereNotNull('summary')
            ->when($conversation, fn ($q) => $q->whereKeyNot($conversation->id))->value('summary');
        $system = $this->systemPrompt($question, $locale)
            .($previous ? "\n\n## Summary of this client's previous conversation (for context)\n".Str::limit($previous, 800) : '')
            .($client->isSite() ? self::siteChannelNote($client) : '')
            ."\n\n## Reply language\n".self::LANGUAGE_RULES[$language];

        $messages = array_merge(
            [['role' => 'system', 'content' => $system]],
            $history,
            // The script note rides on the question itself (not stored): models drift to the
            // script of the facts above (Uzbek Latin) unless reminded at the point of answering.
            [['role' => 'user', 'content' => Str::limit($question, 2000).self::LANGUAGE_NOTES[$language]]],
        );

        $text = $this->chat($messages);
        if ($text === null) {
            return null;
        }

        $reply = self::parseReply($text);
        KnowledgeRequests::record($client, $conversation, $question, $reply->requests, $language);

        return $reply;
    }

    /**
     * Pull [[guide:ID]] markers out of the model's text: they become verbatim
     * guides (steps + barcode images) sent by the server. Unknown/inactive ids
     * are dropped, so the model can't make the bot send something that doesn't exist.
     */
    public static function parseReply(string $text): AiReply
    {
        preg_match_all('/\[\[\s*guide\s*:\s*(\d+)\s*\]\]/i', $text, $m);
        $ids = array_values(array_unique(array_map('intval', $m[1])));
        $guides = $ids
            ? BotKnowledge::with('images')->where('kind', 'guide')->where('is_active', true)->whereIn('id', $ids)->get()
                ->sortBy(fn ($g) => array_search($g->id, $ids, true))->values()
            : collect();

        // [[request: RU title | UZ title | model]] — a setting the client needs that has no guide yet.
        preg_match_all('/\[\[\s*request\s*:([^\]]*)\]\]/iu', $text, $rm);
        $requests = [];
        foreach ($rm[1] as $raw) {
            $parts = array_map('trim', explode('|', $raw));
            if (($parts[0] ?? '') === '') {
                continue;
            }
            $model = $parts[2] ?? '';
            $requests[] = ['ru' => $parts[0], 'uz' => $parts[1] ?? '', 'model' => in_array(mb_strtolower($model), ['', '-', '—', 'unknown', 'нет'], true) ? null : $model];
        }

        // [[lead: summary for the seller | model]] — the client wants to buy / asks price, stock, quantity.
        $lead = null;
        if (preg_match('/\[\[\s*lead\s*:([^\]]*)\]\]/iu', $text, $lm)) {
            $parts = array_map('trim', explode('|', $lm[1]));
            $model = $parts[1] ?? '';
            $lead = ['summary' => Str::limit($parts[0] ?? '', 500), 'model' => in_array(mb_strtolower($model), ['', '-', '—', 'unknown', 'нет'], true) ? null : $model];
        }

        $clean = trim(preg_replace(['/\[\[\s*guide\s*:\s*\d+\s*\]\]/i', '/\[\[\s*request\s*:[^\]]*\]\]/iu', '/\[\[\s*lead\s*:[^\]]*\]\]/iu'], '', $text));

        return new AiReply(self::plainText($clean), $guides, $requests, $lead);
    }

    /**
     * Manager-facing summary of a finished conversation (in Russian):
     * ['summary' => string, 'interest' => high|medium|low] or [] if the AI is unavailable.
     */
    public function summarize(TelegramConversation $conversation): array
    {
        if (! self::configured()) {
            return [];
        }

        $transcript = $conversation->messages()->get()
            ->map(fn ($m) => ($m->role === 'assistant' ? 'Assistant: ' : 'Client: ').Str::limit($m->text, 800))
            ->implode("\n");
        if (trim($transcript) === '') {
            return [];
        }

        $text = $this->chat([
            ['role' => 'system', 'content' => <<<'PROMPT'
                You summarize a sales chat between a client and the Winson barcode-equipment assistant for a sales manager.
                Write the summary in Russian, 2–5 short lines: what the client needs (purpose, place, codes, connection, form, volume),
                which Winson models were recommended or discussed, open questions, and the next step for the manager.
                Rate purchase interest: "high" (concrete need, asked about price/availability/quantity or ready to buy),
                "medium" (exploring options for a real need), "low" (general questions / off-topic).
                Answer with JSON only: {"summary": "...", "interest": "high|medium|low"}
                PROMPT],
            ['role' => 'user', 'content' => $transcript],
        ], 400);

        if ($text === null) {
            return [];
        }
        if (preg_match('/\{.*\}/s', $text, $m) && is_array($json = json_decode($m[0], true))) {
            return [
                'summary' => isset($json['summary']) ? Str::limit(trim((string) $json['summary']), 1500) : null,
                'interest' => in_array($json['interest'] ?? null, ['high', 'medium', 'low'], true) ? $json['interest'] : null,
            ];
        }

        return ['summary' => Str::limit(trim($text), 1500), 'interest' => null];
    }

    /** The admin "✨ AI" SEO button needs a token (not just a base URL). */
    public static function seoAvailable(): bool
    {
        return self::configured() && filled(config('services.ai.api_key'));
    }

    /**
     * Meta title + description (uz/ru) for a catalog product page.
     * $page = name_uz/ru, description_uz/ru, category_uz/ru, specs (readable lines).
     * Returns ['meta_title_uz' => …, …] trimmed to the limits, or null on failure.
     */
    public function seoMeta(array $page): ?array
    {
        if (! self::seoAvailable()) {
            return null;
        }

        $facts = collect([
            'Model (uz): '.($page['name_uz'] ?? ''),
            'Model (ru): '.($page['name_ru'] ?? ''),
            'Category (uz/ru): '.($page['category_uz'] ?? '').' / '.($page['category_ru'] ?? ''),
            'Description (uz): '.Str::limit(RichText::text((string) ($page['description_uz'] ?? '')), 1200),
            'Description (ru): '.Str::limit(RichText::text((string) ($page['description_ru'] ?? '')), 1200),
            'Characteristics: '.($page['specs'] ?: '—'),
        ])->implode("\n");

        $text = $this->chat([
            ['role' => 'system', 'content' => <<<'PROMPT'
                You write SEO meta tags for a product page of an official Winson barcode-equipment catalog in Uzbekistan
                (barcode scanners, data collection terminals, smart POS terminals). Customers search in Uzbek (Latin script)
                and Russian, often with the model number and words like "sotib olish / купить", "Toshkent / Ташкент".
                Rules:
                - meta_title: max 55 characters, starts with the model, then the product type; do NOT add "Winson" at the
                  end (the site appends " — Winson"). Uzbek in Latin script.
                - meta_description: 140–160 characters, the main use and 1–2 key facts, ends with a short call to action
                  (uz: "Narxini so'rang." / ru: "Узнайте цену.").
                - Use ONLY the facts given. Never invent prices, specs, stock, delivery or warranty terms.
                - Natural language, no keyword stuffing, no quotes or emojis.
                Answer with JSON only:
                {"meta_title_uz": "...", "meta_title_ru": "...", "meta_description_uz": "...", "meta_description_ru": "..."}
                PROMPT],
            ['role' => 'user', 'content' => $facts],
        ], 500);

        if ($text === null || ! preg_match('/\{.*\}/s', $text, $m) || ! is_array($json = json_decode($m[0], true))) {
            return null;
        }

        // Collapse whitespace, strip quotes; too long → cut at the last whole word.
        $clean = function ($v, int $max) {
            $v = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v)), " \"'«»");
            if (mb_strlen($v) <= $max) {
                return $v;
            }
            $cut = mb_substr($v, 0, $max + 1);

            return rtrim(mb_substr($cut, 0, mb_strrpos($cut, ' ') ?: $max), ' ,.;:—-');
        };
        $out = [
            'meta_title_uz' => $clean($json['meta_title_uz'] ?? '', 70),
            'meta_title_ru' => $clean($json['meta_title_ru'] ?? '', 70),
            'meta_description_uz' => $clean($json['meta_description_uz'] ?? '', 200),
            'meta_description_ru' => $clean($json['meta_description_ru'] ?? '', 200),
        ];

        return in_array('', $out, true) ? null : $out;
    }

    /** One chat-completions call; returns the text or null (logged) on any failure. */
    private function chat(array $messages, int $maxTokens = 700): ?string
    {
        try {
            $response = Http::timeout(config('services.ai.timeout', 30))
                ->withToken((string) config('services.ai.api_key'))
                ->asJson()
                ->post(rtrim(config('services.ai.base_url'), '/').'/chat/completions', array_filter([
                    'model' => config('services.ai.model'),
                    'messages' => $messages,
                    // Only when set: newer models (e.g. Claude) reject a temperature parameter.
                    'temperature' => config('services.ai.temperature'),
                    // Reasoning models (e.g. Claude) spend part of max_tokens thinking before
                    // they answer: AI_MAX_TOKENS raises the floor so the answer isn't cut to "".
                    'max_tokens' => max($maxTokens, (int) config('services.ai.max_tokens')),
                ], fn ($v) => $v !== null));

            $text = $response->json('choices.0.message.content');
            if (! $response->successful() || ! is_string($text) || trim($text) === '') {
                Log::warning('AI call failed', ['status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);

                return null;
            }

            return $text;
        } catch (Throwable $e) {
            Log::warning('AI call error: '.$e->getMessage());

            return null;
        }
    }

    /** Cyrillic → ru (for links/fallbacks); the model itself mirrors the user's language. */
    /** Site locale (catalog links, knowledge texts) for a reply language. No English site: en → uz. */
    public static function guessLocale(string $text): string
    {
        return self::localeFor(self::detectLanguage($text) ?? 'uz_latn');
    }

    public static function localeFor(string $language): string
    {
        return $language === 'ru' ? 'ru' : 'uz';
    }

    /** Told to the model last, so it wins over the language of the facts/catalog above. */
    public const LANGUAGE_RULES = [
        'uz_latn' => "The client writes in Uzbek (Latin script). Reply in Uzbek, Latin script (o', g', sh, ch).",
        'uz_cyrl' => 'The client writes in Uzbek (Cyrillic script). Reply in Uzbek, Cyrillic script (ў, қ, ғ, ҳ) — NOT in Russian. The facts and catalog above are in Uzbek Latin or Russian: transliterate/translate them; keep model names and links as they are.',
        'ru' => 'The client writes in Russian. Reply in Russian.',
        'en' => 'The client writes in English. Reply in English. The facts and catalog above are in Uzbek/Russian: translate them; keep model names and links as they are.',
    ];

    /** Appended to the client's question for the model only. */
    public const LANGUAGE_NOTES = [
        'uz_latn' => '',
        'uz_cyrl' => "\n\n(Javobni o'zbek tilida, KIRILL yozuvida yozing: ў, қ, ғ, ҳ. Lotin yozuvida emas, rus tilida emas.)",
        'ru' => '',
        'en' => "\n\n(Reply in English.)",
    ];

    /**
     * uz_latn | uz_cyrl | ru | en, or null when the text gives no clue
     * (a model number, "ok", emoji). Uzbek Cyrillic = Cyrillic with ў/қ/ғ/ҳ
     * or typical Uzbek words; English vs Uzbek Latin = which common words win.
     */
    public static function detectLanguage(string $text): ?string
    {
        $t = mb_strtolower($text);

        if (preg_match('/\p{Cyrillic}/u', $t)) {
            $uzbek = preg_match('/[ўқғҳ]/u', $t)
                || preg_match('/(?<!\p{L})(ва|учун|керак|менга|нима|билан|мумкин|эмас|борми|қанча|салом|рахмат|канча|кандай|ишламаяпти|сканерни|сизда|бизга)(?!\p{L})/u', $t);

            return $uzbek ? 'uz_cyrl' : 'ru';
        }

        $words = fn (string $list) => preg_match_all('/(?<![\p{L}\'])('.$list.')(?![\p{L}])/u', $t);
        $uz = $words("va|uchun|kerak|menga|nima|bilan|mumkin|emas|bormi|bor|yo['ʻ’`]?q|qanday|qancha|narxi|salom|rahmat|skaner|skanerni|ishlamayapti|ishlaydimi|qanaqa|bu|ham|siz|sizda|bizga|kerakmi|bo['ʻ’`]?ladimi|o['ʻ’`]?qiydimi")
            + preg_match_all("/[og]['ʻ’`]/u", $t);
        $en = $words('the|is|are|what|how|need|can|do|does|price|hello|hi|scanner|scanners|please|you|my|for|with|which|want|buy|works?|read|connect|thanks|thank');

        if ($uz === 0 && $en === 0) {
            return null;
        }

        return $en > $uz ? 'en' : 'uz_latn';
    }

    /** Telegram gets plain text: strip Markdown the model may still produce; stay under 4096 chars. */
    public static function plainText(string $text): string
    {
        $text = preg_replace('/^#{1,6}\s*/m', '', $text);
        $text = preg_replace('/(\*\*|__|`{1,3})/', '', $text);
        $text = preg_replace('/^\s*[*-]\s+/m', '• ', $text);
        $text = preg_replace('/\[([^\]]+)\]\((https?:[^)]+)\)/', '$1: $2', $text);

        return Str::limit(trim($text), 3500);
    }

    /** Catalogs up to this size are given to the model in full; bigger ones → search matches only. */
    private const FULL_CATALOG_LIMIT = 80;

    /** Editable instructions (role, scope, consulting flow, style, practice notes). */
    public const INSTRUCTIONS_FILE = 'resources/ai/telegram-assistant.md';

    private function systemPrompt(string $question, string $locale): string
    {
        app()->setLocale($locale);
        URL::defaults(['locale' => $locale]);

        $line = function (Product $p) {
            $specs = FeatureTable::for($p)->flatten(1)->map(fn ($r) => $r[0]->name.': '.$r[1])->implode('; ');
            $desc = Str::limit((string) $p->description, 220);

            return "- {$p->name} [{$p->category?->name}] — {$desc}".($specs ? " | {$specs}" : '').' | '.route('catalog.item', [$p->category, $p]);
        };

        $query = Product::with('category', 'featureValues.feature', 'featureValues.option')->whereHas('category');
        if ((clone $query)->count() <= self::FULL_CATALOG_LIMIT) {
            $catalogTitle = 'FULL CATALOG (all models we sell)';
            $products = $query->orderBy('category_id')->orderBy('sort_order')->get();
        } else {
            $catalogTitle = 'MODELS MATCHING THE QUESTION (site search; there are more in the catalog)';
            $ids = $this->search->search($question, 12)['products']->pluck('id');
            $products = $query->whereIn('id', $ids)->get();
        }
        $catalog = $products->map($line)->implode("\n") ?: '- (no matching models)';

        $categories = Category::withCount('products')->orderBy('sort_order')->get()
            ->map(fn ($c) => "- {$c->name} ({$c->products_count}) — ".route('catalog.category', $c))->implode("\n");

        $contacts = Contacts::all();
        $contactLine = collect([
            $contacts['phone'] ? 'phone '.$contacts['phone'] : null,
            $contacts['email'] ? 'email '.$contacts['email'] : null,
            $contacts['telegram_url'] ? 'Telegram '.$contacts['telegram_url'] : null,
        ])->filter()->implode(', ') ?: 'the "Narx so\'rash / Запросить цену" button on any product page';

        // HTML comments in the .md are notes for editors, not for the model.
        $instructions = preg_replace('/<!--.*?-->/s', '', self::instructions());
        $instructions = str_replace('{contacts}', $contactLine, $instructions);

        return trim($instructions)."\n\n"
            .$this->knowledgeSection($locale)
            .self::leadProtocol()
            ."## Catalog categories\n{$categories}\n\n"
            ."## {$catalogTitle}\n{$catalog}\n\n"
            .'Full catalog: '.route('catalog.index');
    }

    /** Admin-edited copy (survives deploys) if it exists, else the default in the repo. */
    public const INSTRUCTIONS_OVERRIDE = 'app/ai/telegram-assistant.md'; // under storage/

    public static function instructionsPath(): string
    {
        $override = storage_path(self::INSTRUCTIONS_OVERRIDE);

        return is_file($override) ? $override : base_path(self::INSTRUCTIONS_FILE);
    }

    public static function instructionsOverridden(): bool
    {
        return is_file(storage_path(self::INSTRUCTIONS_OVERRIDE));
    }

    /**
     * Taught knowledge (/admin → Chatbot training) + the guide protocol. The
     * protocol lives here, not in the editable .md, so it can't be edited away.
     */
    private function knowledgeSection(string $locale): string
    {
        $items = BotKnowledge::with('products')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        if ($items->isEmpty()) {
            return "## Scanner setting guides\nNone yet. If a client asks how to configure a scanner (enable/disable code types, interface, suffix/Enter, beep…), do NOT invent steps or programming barcodes — say there is no instruction for it yet and offer a manager.\n\n"
                .self::requestProtocol();
        }

        $faq = $items->where('kind', 'faq')->map(fn ($k) => '- '.$k->title($locale).' ['.$k->modelsLabel().']: '.Str::limit($k->content($locale), 600))->implode("\n");
        $guides = $items->where('kind', 'guide')->map(fn ($k) => "- [[guide:{$k->id}]] {$k->title_uz} / {$k->title_ru} — models: ".$k->modelsLabel()
            .($k->keywords ? ' — e.g. '.Str::limit(preg_replace('/\s*\R\s*/u', '; ', trim($k->keywords)), 300) : ''))->implode("\n");

        return ($faq ? "## Facts taught by the company (use them, in the client's language)\n{$faq}\n\n" : '')
            ."## Scanner setting guides\n"
            ."Guides contain exact steps and programming barcodes. Protocol:\n"
            ."- When the client asks how to configure/set up a scanner and a guide below matches BOTH the request and the client's model (or is for ALL models), answer with one short sentence and the guide's marker on its own line, e.g. \"Here is how:\\n[[guide:12]]\". The bot replaces the marker with the steps and barcode images.\n"
            ."- If the matching guide is for specific models and the client hasn't said which model they have, ask for the model first (it is printed on the label under the scanner).\n"
            ."- Never write setting steps or programming barcodes yourself and never invent a marker. If no guide matches, say there is no instruction for that yet and offer a manager.\n"
            ."- Use at most 2 markers per answer.\n"
            .($guides ?: '- (no guides yet)')."\n\n"
            .self::requestProtocol();
    }

    /** How to hand a buying client to the sellers (Lead + Telegram alert, once per conversation). */
    private static function leadProtocol(): string
    {
        return "## Buying intent → pass the client to a seller\n"
            ."When the client shows buying intent — asks the price or cost, wants to buy or order, asks about availability/stock, delivery or payment, names a quantity, asks for an invoice or a commercial offer, or asks for a manager/seller to contact them — add ONE line at the very end of your answer:\n"
            ."[[lead: <one line in Russian for the seller: what the client wants, model(s), quantity, purpose> | <main model or ->]]\n"
            ."Example: [[lead: Нужны 3 сканера 2D для аптеки, спрашивает цену WAI-5900 | WAI-5900]]\n"
            ."The marker is hidden from the client; a seller gets the request with the client's name and phone right away. In your answer tell the client in one sentence that you've passed the request and a manager will contact them with price and availability (no promised time), and keep helping with the model choice. Never state a price yourself. Add the marker again later in the conversation only if the client asks about something new to buy. Don't add it for setup/technical questions or general browsing.\n\n";
    }

    /**
     * The same assistant answering in the website chat widget (channel "site"):
     * no Telegram UI, the visitor is anonymous until they leave a phone.
     * Protocol text stays in PHP (not the editable .md).
     */
    private static function siteChannelNote(TelegramClient $client): string
    {
        return "\n\n## Channel: website chat\n"
            ."You are the chat window on the Winson website, not the Telegram bot. Telegram buttons and commands (\"End conversation\", /start, /lang, the Katalog menu button, sharing a contact) don't exist here — never mention them. The visitor is already on the site, so link catalog pages directly.\n"
            .($client->phone
                ? "The visitor has left their phone number, so the seller can call them back.\n"
                : "The visitor is anonymous (no phone yet). When you add a [[lead: …]] marker, this chat window shows a short name + phone form right below your message (not elsewhere on the page): say in one sentence that a manager will call back once they leave their number in that form — don't ask them to type the number in the chat and don't send them to other forms or buttons.\n")
            ."For a missing setting guide ([[request: …]]): say the team will prepare the instruction and suggest the Telegram bot or the contacts to receive it — it can't be sent to this chat later.";
    }

    /** How to flag a setting we have no guide for (logged + becomes a draft for admins). */
    private static function requestProtocol(): string
    {
        $open = KnowledgeRequests::openDraftTitles();

        return "## Settings we don't have a guide for yet\n"
            ."When the client needs a specific scanner SETTING (e.g. send only the first N characters of a Data Matrix, replace or delete the GS character, add Enter, enable a code type, change interface) and no active guide above matches it for their model, add ONE line at the very end of your answer:\n"
            ."[[request: <short setting name in Russian> | <same in Uzbek Latin> | <scanner model or ->]]\n"
            ."Include concrete values in the name (e.g. \"Передавать только первые 35 символов Data Matrix\"). The marker is hidden from the client and passed to the team, who will prepare the instruction. Tell the client in one sentence that you've passed the request and the instruction will be sent here when it's ready (no promised time), and still give the general advice you can. Don't add the marker for general questions, choosing a scanner, or when a matching guide exists.\n"
            .($open ? "Requests already waiting — if one matches, copy its Russian name EXACTLY:\n- ".implode("\n- ", $open)."\n" : '')
            ."\n";
    }

    /** The instructions file; a minimal built-in fallback if it's missing. */
    public static function instructions(): string
    {
        $path = self::instructionsPath();

        return is_file($path)
            ? (string) file_get_contents($path)
            : 'You are the Winson sales consultant. Only discuss Winson barcode scanning equipment. Reply in the client\'s language, plain text. Never invent prices or specs. Contacts: {contacts}.';
    }
}
