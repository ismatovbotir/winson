<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\TelegramClient;
use App\Support\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram Mini App: the catalog inside Telegram (opened from the bot's menu
 * button). Pages live under /tg/{locale}/…; the product page's main button
 * opens the store link set in admin → Settings → Telegram Web App.
 */
class TelegramAppController extends Controller
{
    /** /tg — picks uz/ru from the Telegram user's language in JS, then redirects. */
    public function entry()
    {
        return view('tg.entry');
    }

    public function home()
    {
        return view('tg.home', [
            'categories' => Category::withCount('products')->orderBy('sort_order')->get(),
        ]);
    }

    public function category(Category $category)
    {
        $category->load(['products' => fn ($q) => $q->with('featureValues.feature', 'featureValues.option')]);

        return view('tg.category', compact('category'));
    }

    public function product(Category $category, Product $product)
    {
        abort_unless($product->category_id === $category->id, 404);
        $product->load('images', 'featureValues.feature', 'featureValues.option');

        return view('tg.product', compact('category', 'product'));
    }

    /**
     * POST /tg/session — the Mini App asks whether the Telegram user opening it
     * is a registered bot client (shared their phone). Identity comes only from
     * Telegram's signed initData.
     */
    public function session(Request $request): JsonResponse
    {
        $user = Telegram::validateInitData($request->input('init_data'));
        if (! $user) {
            return response()->json(['ok' => false, 'registered' => false], 403);
        }

        $registered = TelegramClient::where('telegram_user_id', $user['id'])->whereNotNull('registered_at')->where('is_blocked', false)->exists();

        return response()->json(['ok' => true, 'registered' => $registered]);
    }
}
