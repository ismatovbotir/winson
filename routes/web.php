<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SiteChatController;
use App\Http\Controllers\TelegramAppController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Public site — every page lives under /uz/… or /ru/… so each language has its
| own URL (needed for hreflang/canonical). SetLocale reads the {locale}
| parameter, drops it before controllers run, and sets URL::defaults so
| route('catalog.index') etc. keep working without passing a locale.
*/
Route::get('/', [LocaleController::class, 'root'])->name('root');

Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

Route::prefix('{locale}')->where(['locale' => 'uz|ru'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    // Old section names (/uz/katalog/…, /uz/category/…) → 301 to /uz/catalog/….
    Route::get('{old}/{path?}', [LocaleController::class, 'legacySection'])
        ->where(['old' => 'katalog|category', 'path' => '.*']);

    // Pre-rename category slugs (scan_engine → scan-engine …) → 301.
    Route::get('catalog/{slug}/{rest?}', [LocaleController::class, 'legacyCategory'])
        ->where('slug', LocaleController::legacySlugPattern());

    Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
    Route::get('catalog/{category:slug}', [CatalogController::class, 'category'])->name('catalog.category');
    Route::get('catalog/{category:slug}/{product:slug}', [CatalogController::class, 'item'])->name('catalog.item');

    Route::get('search', [SearchController::class, 'index'])->name('search.index');
    Route::get('search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:search')->name('search.suggest');

    Route::get('news', [NewsController::class, 'index'])->name('news.index');
    Route::get('news/{article:slug}', [NewsController::class, 'show'])->name('news.show');

    // "Narx so'rash" modal → lead + Telegram alert to managers.
    Route::post('quote', [QuoteController::class, 'store'])->middleware('throttle:quote')->name('quote.store');

    // Site chat widget = the bot's AI assistant on the website (SiteChatController).
    Route::get('chat', [SiteChatController::class, 'history'])->middleware('throttle:chat')->name('chat.history');
    Route::post('chat', [SiteChatController::class, 'send'])->middleware('throttle:chat')->name('chat.send');
    Route::post('chat/contact', [SiteChatController::class, 'contact'])->middleware('throttle:chat')->name('chat.contact');
});

/*
| Telegram Mini App (catalog inside Telegram) + bot webhook. See
| TelegramAppController / TelegramWebhookController and `telegram:setup`.
*/
Route::get('tg', [TelegramAppController::class, 'entry'])->name('tg.entry');
Route::post('tg/session', [TelegramAppController::class, 'session'])->middleware('throttle:tg-session')->name('tg.session');
Route::prefix('tg/{locale}')->where(['locale' => 'uz|ru'])->name('tg.')->group(function () {
    Route::get('/', [TelegramAppController::class, 'home'])->name('home');
    Route::get('c/{category:slug}', [TelegramAppController::class, 'category'])->name('category');
    Route::get('p/{category:slug}/{product:slug}', [TelegramAppController::class, 'product'])->name('product');
});
// No rate limit: protected by the webhook secret, and all bot traffic comes from a few Telegram IPs.
Route::post('telegram/webhook', TelegramWebhookController::class)->name('telegram.webhook');

// URLs from before the locale prefix → 301 to the /uz/ version.
Route::get('{section}/{path?}', [LocaleController::class, 'legacy'])
    ->where(['section' => 'katalog|catalog|category|news', 'path' => '.*']);

// Admin UI language (session-based; public pages use the URL prefix instead).
Route::get('til/{lang}', function (Request $request, string $lang) {
    if (! in_array($lang, config('app.supported_locales', ['uz', 'ru']), true)) {
        abort(404);
    }

    $request->session()->put('locale', $lang);

    // Only go back to a page on this site — back() alone trusts the Referer
    // header, which would make this an open redirect.
    $previous = url()->previous('/');

    return redirect(parse_url($previous, PHP_URL_HOST) === $request->getHost() ? $previous : '/');
})->name('locale.switch');

/*
| Admin CMS — not locale-prefixed, not indexed. Any `users` row is an admin.
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [Admin\AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.attempt');

    Route::middleware('admin.auth')->group(function () {
        Route::post('logout', [Admin\AuthController::class, 'logout'])->name('logout');
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::get('statistics', Admin\StatisticsController::class)->name('statistics');

        Route::resource('categories', Admin\CategoryController::class)->except(['show']);
        Route::post('products/reorder', [Admin\ProductController::class, 'reorder'])->name('products.reorder');
        Route::post('products/seo-suggest', [Admin\ProductController::class, 'seoSuggest'])->middleware('throttle:ai-seo')->name('products.seo-suggest');
        Route::resource('products', Admin\ProductController::class)->except(['show']);
        Route::resource('features', Admin\FeatureController::class)->except(['show']);
        Route::resource('articles', Admin\ArticleController::class)->except(['show']);
        Route::post('article-images', Admin\ArticleImageController::class)->middleware('throttle:uploads')->name('article-images.store');
        Route::resource('banners', Admin\BannerController::class)->except(['show']);

        Route::get('menu', [Admin\MenuController::class, 'edit'])->name('menu.edit');
        Route::put('menu', [Admin\MenuController::class, 'update'])->name('menu.update');

        Route::resource('bot-knowledge', Admin\BotKnowledgeController::class)->except(['show'])->parameters(['bot-knowledge' => 'botKnowledge']);
        Route::post('bot-knowledge/{botKnowledge}/send-waiting', [Admin\BotKnowledgeController::class, 'sendWaiting'])->middleware('throttle:uploads')->name('bot-knowledge.send-waiting');
        Route::patch('bot-knowledge-requests/{request}/dismiss', [Admin\BotKnowledgeController::class, 'dismissRequest'])->name('bot-knowledge.requests.dismiss');
        Route::get('bot/instructions', [Admin\BotTrainingController::class, 'instructions'])->name('bot.instructions');
        Route::put('bot/instructions', [Admin\BotTrainingController::class, 'saveInstructions'])->name('bot.instructions.save');
        Route::delete('bot/instructions', [Admin\BotTrainingController::class, 'resetInstructions'])->name('bot.instructions.reset');
        Route::get('bot/playground', [Admin\BotTrainingController::class, 'playground'])->name('bot.playground');
        Route::post('bot/playground', [Admin\BotTrainingController::class, 'ask'])->middleware('throttle:uploads')->name('bot.playground.ask');

        Route::get('leads', [Admin\LeadController::class, 'index'])->name('leads.index');
        Route::patch('leads/{lead}', [Admin\LeadController::class, 'update'])->name('leads.update');
        Route::get('telegram-clients', [Admin\TelegramClientController::class, 'index'])->name('telegram-clients.index');
        Route::get('telegram-clients/{client}', [Admin\TelegramClientController::class, 'show'])->name('telegram-clients.show');
        Route::patch('telegram-clients/{client}', [Admin\TelegramClientController::class, 'update'])->name('telegram-clients.update');

        Route::get('hero', [Admin\HeroController::class, 'edit'])->name('hero.edit');
        Route::put('hero', [Admin\HeroController::class, 'update'])->name('hero.update');

        Route::get('page-content', [Admin\PageContentController::class, 'edit'])->name('page-content.edit');
        Route::put('page-content', [Admin\PageContentController::class, 'update'])->name('page-content.update');

        // Settings tabs: general (= settings.edit), SEO & analytics, Telegram, AI / MCP.
        Route::get('settings', [Admin\SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [Admin\SettingController::class, 'update'])->name('settings.update');
        Route::get('settings/seo', [Admin\SettingController::class, 'seo'])->name('settings.seo');
        Route::put('settings/seo', [Admin\SettingController::class, 'updateSeo'])->name('settings.seo.update');
        Route::get('settings/ai', [Admin\SettingController::class, 'ai'])->name('settings.ai');
        Route::get('settings/telegram', [Admin\TelegramSettingsController::class, 'show'])->name('settings.telegram');
        Route::put('settings/telegram', [Admin\TelegramSettingsController::class, 'update'])->name('settings.telegram.update');
        Route::post('settings/telegram/webhook', [Admin\TelegramSettingsController::class, 'setWebhook'])->name('settings.telegram.webhook');
        Route::delete('settings/telegram/webhook', [Admin\TelegramSettingsController::class, 'deleteWebhook'])->name('settings.telegram.webhook.delete');
        Route::post('settings/telegram/setup', [Admin\TelegramSettingsController::class, 'setup'])->name('settings.telegram.setup');
        Route::post('settings/telegram/recipients', [Admin\TelegramRecipientController::class, 'store'])->name('settings.telegram.recipients.store');
        Route::put('settings/telegram/recipients/{recipient}', [Admin\TelegramRecipientController::class, 'update'])->name('settings.telegram.recipients.update');
        Route::delete('settings/telegram/recipients/{recipient}', [Admin\TelegramRecipientController::class, 'destroy'])->name('settings.telegram.recipients.destroy');
        Route::post('settings/telegram/recipients/{recipient}/test', [Admin\TelegramRecipientController::class, 'test'])->middleware('throttle:uploads')->name('settings.telegram.recipients.test');

        Route::post('mcp/token', [Admin\McpController::class, 'token'])->name('mcp.token');
        Route::delete('mcp/token', [Admin\McpController::class, 'revoke'])->name('mcp.revoke');
        Route::put('mcp/permissions', [Admin\McpController::class, 'permissions'])->name('mcp.permissions');
    });
});
