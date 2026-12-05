<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SeoController;
use App\Models\Setting;
use App\Support\Contacts;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Settings, split into tabs (admin/settings/_tabs): General & contacts, SEO &
 * analytics, Telegram (TelegramSettingsController), AI / MCP. Each tab saves
 * only its own keys.
 */
class SettingController extends Controller
{
    /** Tab → form sections → setting keys, in display order. */
    public const TABS = [
        'general' => [
            'contacts' => Contacts::KEYS,
        ],
        'seo' => [
            'seo' => [
                'seo_indexing',
                'seo_catalog_title_uz', 'seo_catalog_title_ru',
                'seo_catalog_description_uz', 'seo_catalog_description_ru',
                'seo_news_title_uz', 'seo_news_title_ru',
                'seo_news_description_uz', 'seo_news_description_ru',
                'seo_same_as',
            ],
            'analytics' => [
                'google_analytics_id',
                'yandex_metrica_id',
                'google_site_verification',
                'yandex_site_verification',
            ],
        ],
        'telegram' => [
            'web_app' => ['tg_store_url'],
        ],
    ];

    /** General & contacts (also the admin.settings.edit entry point). */
    public function edit()
    {
        return $this->form('general');
    }

    public function update(Request $request)
    {
        return $this->save($request, 'general');
    }

    public function seo()
    {
        return $this->form('seo');
    }

    public function updateSeo(Request $request)
    {
        return $this->save($request, 'seo');
    }

    /** AI provider status + MCP token/permissions (forms post to McpController). */
    public function ai()
    {
        return view('admin.settings.ai');
    }

    /** Current values of a tab, grouped by section. */
    public static function values(string $tab): Collection
    {
        return collect(self::TABS[$tab])->map(fn ($keys) => Setting::getMany($keys));
    }

    private function form(string $tab)
    {
        return view('admin.settings.edit', [
            'tab' => $tab,
            'groups' => self::values($tab),
            'formAction' => route($tab === 'general' ? 'admin.settings.update' : 'admin.settings.seo.update'),
        ]);
    }

    /** Validate + store the keys of one tab (other tabs' keys are left alone). */
    public function save(Request $request, string $tab)
    {
        $keys = array_merge(...array_values(self::TABS[$tab]));

        // Accept "@name", "name" or a full t.me link for Telegram; store the bare username.
        if ($request->filled('contact_telegram')) {
            $request->merge(['contact_telegram' => preg_replace(
                '~^(https?://)?(t\.me/|telegram\.me/)?@?~i', '', trim($request->input('contact_telegram'))
            )]);
        }

        // Store link typed without a scheme ("t.me/shop", "shop.uz") → https://. Other
        // schemes (javascript:, data:…) are left as typed, so validation rejects them.
        $store = trim((string) $request->input('tg_store_url'));
        if ($store !== '' && ! preg_match('~^[a-z][a-z0-9+.-]*:~i', $store)) {
            $request->merge(['tg_store_url' => 'https://'.ltrim($store, '/')]);
        }

        $data = $request->validate(array_intersect_key(self::rules(), array_flip($keys)));

        if (in_array('seo_indexing', $keys, true)) {
            // Checkbox: unchecked = search engines blocked (robots.txt Disallow: /).
            $data['seo_indexing'] = $request->boolean('seo_indexing') ? '1' : '0';
        }

        // Social/profile links for Organization.sameAs: one URL per line, http(s) only.
        if (! empty($data['seo_same_as'])) {
            $data['seo_same_as'] = collect(preg_split('/\s+/', $data['seo_same_as']))
                ->filter(fn ($u) => preg_match('~^https?://[^\s]+$~i', $u))->unique()->implode("\n") ?: null;
        }

        foreach ($keys as $key) {
            Setting::set($key, $data[$key] ?? null);
        }

        Cache::forget(SeoController::SITEMAP_CACHE);

        return back()->with('status', __('admin.common.saved'));
    }

    private static function rules(): array
    {
        $phone = ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{7,}$/'];

        return [
            'tg_store_url' => ['nullable', 'string', 'max:500', 'regex:~^https?://[^\s]+$~i'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => $phone,
            'contact_whatsapp' => $phone,
            'contact_telegram' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]{4,}$/'],
            'contact_address_uz' => ['nullable', 'string', 'max:255'],
            'contact_address_ru' => ['nullable', 'string', 'max:255'],
            'seo_catalog_title_uz' => ['nullable', 'string', 'max:255'],
            'seo_catalog_title_ru' => ['nullable', 'string', 'max:255'],
            'seo_catalog_description_uz' => ['nullable', 'string', 'max:500'],
            'seo_catalog_description_ru' => ['nullable', 'string', 'max:500'],
            'seo_news_title_uz' => ['nullable', 'string', 'max:255'],
            'seo_news_title_ru' => ['nullable', 'string', 'max:255'],
            'seo_news_description_uz' => ['nullable', 'string', 'max:500'],
            'seo_news_description_ru' => ['nullable', 'string', 'max:500'],
            'seo_same_as' => ['nullable', 'string', 'max:2000'],
            'google_analytics_id' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9-]+$/i'],
            'yandex_metrica_id' => ['nullable', 'digits_between:1,20'],
            'google_site_verification' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
            'yandex_site_verification' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }
}
