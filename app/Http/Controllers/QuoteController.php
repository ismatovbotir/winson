<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Product;
use App\Support\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Narx so'rash" modal on the public site (partials/quote-dialog): the visitor's
 * quote cart (items + qty) and contacts become a `site` lead, and the bot
 * forwards it to the managers' chat. No prices anywhere.
 */
class QuoteController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Honeypot: real visitors never see/fill this field — pretend success.
        if (filled($request->input('website'))) {
            return response()->json(['ok' => true]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-()]{7,25}$/'],
            'model' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
            'page' => ['nullable', 'string', 'max:300'],
        ]);

        $qty = collect($data['items'] ?? [])->pluck('qty', 'id');
        $products = Product::whereIn('id', $qty->keys())->get(['id', 'name_uz', 'name_ru'])->keyBy('id');
        // Keep the visitor's order; names are snapshotted (products may be renamed later).
        $items = $qty->map(fn ($n, $id) => [
            'product_id' => (int) $id,
            'name_uz' => $products[$id]->name_uz,
            'name_ru' => $products[$id]->name_ru,
            'qty' => (int) $n,
        ])->values()->all();

        $model = trim((string) ($data['model'] ?? ''));

        $lead = Lead::create([
            'source' => 'site',
            'product_id' => count($items) === 1 ? $items[0]['product_id'] : null,
            'items' => $items ?: null,
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'message' => trim(implode("\n", array_filter([
                $model !== '' ? '📦 '.$model : null,
                trim((string) ($data['message'] ?? '')) ?: null,
            ]))) ?: null,
            'locale' => app()->getLocale(),
        ]);

        $page = $this->localPage($data['page'] ?? null);
        dispatch(fn () => Telegram::notifyLead($lead, $page))->afterResponse();

        return response()->json(['ok' => true]);
    }

    /** Only our own pages are passed on to the managers (it's client-supplied). */
    private function localPage(?string $page): ?string
    {
        if (! $page || ! str_starts_with($page, '/') || str_starts_with($page, '//')) {
            return null;
        }

        return url(strtok($page, '#'));
    }
}
