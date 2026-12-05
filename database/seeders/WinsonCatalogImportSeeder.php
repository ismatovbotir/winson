<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Feature;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Imports the catalog collected from winsonchina.com (database/data/winson-catalog.json,
 * see .claude/data/README.md). NOT part of DatabaseSeeder — run it by hand:
 *
 *   php artisan db:seed --class=WinsonCatalogImportSeeder
 *
 * Safe to re-run: everything is matched by slug / feature code / image path, nothing
 * is ever deleted. By default it only FILLS what is empty (names, descriptions, SEO
 * meta, cover, feature values), so edits made in /admin survive.
 *
 * env WINSON_IMPORT_OVERWRITE=1 — also replace names, descriptions, SEO meta, cover,
 *     sort order and the values of every feature the JSON states.
 * env WINSON_IMPORT_DOWNLOAD=0  — don't download images; only use files already placed in
 *     storage/app/public/products/winson/ by hand (missing ones are listed as a warning).
 *
 * Images: {slug}-{n}.{jpg|jpeg|png|webp}; -1 = cover, the rest = gallery. A missing file is
 * downloaded from the source URL (one request at a time, timeout + one retry), its real
 * type checked with getimagesize(); existing files are never downloaded again.
 * Requires FeatureSeeder to have run (feature codes + options).
 */
class WinsonCatalogImportSeeder extends Seeder
{
    private const JSON = 'database/data/winson-catalog.json';

    /** Folder on the `public` disk the images live in. */
    public const IMAGE_DIR = 'products/winson';

    private const IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    private bool $overwrite = false;

    private bool $download = true;

    /** @var array<string, Feature> */
    private array $features = [];

    /** Every product slug in the JSON — never a target of the name-based fallback match. */
    private array $jsonSlugs = [];

    private array $missingImages = [];

    private array $warnings = [];

    private array $stats = ['categories_created' => 0, 'products_created' => 0, 'products_updated' => 0,
        'feature_values' => 0, 'images_downloaded' => 0, 'images_added' => 0, 'covers_set' => 0];

    public function run(): void
    {
        $path = base_path(self::JSON);
        if (! is_file($path)) {
            $this->command?->error("Not found: {$path}");

            return;
        }

        $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $this->overwrite = filter_var(env('WINSON_IMPORT_OVERWRITE', false), FILTER_VALIDATE_BOOL);
        $this->download = filter_var(env('WINSON_IMPORT_DOWNLOAD', true), FILTER_VALIDATE_BOOL);

        $this->defineTextFeatures($data['text_feature_definitions'] ?? []);
        $this->features = Feature::with('options')->get()->keyBy('code')->all();
        $this->jsonSlugs = array_flip(array_filter(array_column($data['products'], 'slug')));

        $categories = [];
        foreach ($data['categories'] as $cat) {
            if (! ($cat['enabled'] ?? true)) {
                continue;
            }
            $categories[$cat['slug']] = $this->upsertCategory($cat);
        }

        $total = count($data['products']);
        foreach ($data['products'] as $i => $item) {
            if (empty($item['slug']) || ! isset($categories[$item['category'] ?? ''])) {
                continue; // disabled category or a page that failed to load
            }
            $this->command?->getOutput()?->write("\r  ".($i + 1)."/{$total} {$item['slug']}".str_repeat(' ', 20));
            $this->upsertProduct($item, $categories[$item['category']]);
        }
        $this->command?->getOutput()?->writeln('');

        $this->report();
    }

    private function defineTextFeatures(array $definitions): void
    {
        $sort = (int) Feature::max('sort_order');
        foreach ($definitions as $def) {
            $feature = Feature::firstOrCreate(['code' => $def['code']], [
                'group' => in_array($def['group'], Feature::GROUPS, true) ? $def['group'] : 'other',
                'type' => 'text',
                'name_uz' => $def['name_uz'],
                'name_ru' => $def['name_ru'],
                'is_filterable' => false,
                'sort_order' => ++$sort,
            ]);
            if ($feature->type !== 'text') {
                $this->warnings[] = "Feature '{$def['code']}' already exists with type {$feature->type} — text values for it are skipped.";
            } elseif ($this->overwrite) {
                $feature->update(['name_uz' => $def['name_uz'], 'name_ru' => $def['name_ru']]);
            }
        }
    }

    private function upsertCategory(array $cat): Category
    {
        $category = Category::firstWhere('slug', $cat['slug']);
        if (! $category) {
            $this->stats['categories_created']++;

            return Category::create([
                'slug' => $cat['slug'],
                'name_uz' => $cat['name_uz'],
                'name_ru' => $cat['name_ru'],
                'sort_order' => (int) Category::max('sort_order') + 1,
            ]);
        }

        $this->fill($category, ['name_uz' => $cat['name_uz'], 'name_ru' => $cat['name_ru']]);
        $category->save();

        return $category;
    }

    private function upsertProduct(array $item, Category $category): void
    {
        $product = $this->findProduct($item);
        $isNew = ! $product;

        if ($isNew) {
            $product = new Product([
                'slug' => $item['slug'],
                'category_id' => $category->id,
                // Site listing position (main models first, as winsonchina.com lists them).
                'sort_order' => $item['sort_order'] ?? ((int) Product::where('category_id', $category->id)->max('sort_order') + 1),
            ]);
        } elseif ($this->overwrite && isset($item['sort_order'])) {
            $product->sort_order = $item['sort_order'];
        }

        $this->fill($product, [
            'name_uz' => $item['name_uz'] ?? $item['name'],
            'name_ru' => $item['name_ru'] ?? $item['name'],
            'description_uz' => $item['description_uz'] ?? null,
            'description_ru' => $item['description_ru'] ?? null,
            'meta_title_uz' => $item['meta_title_uz'] ?? null,
            'meta_title_ru' => $item['meta_title_ru'] ?? null,
            'meta_description_uz' => $item['meta_description_uz'] ?? null,
            'meta_description_ru' => $item['meta_description_ru'] ?? null,
        ], $isNew);

        // Cover = first image.
        $images = $item['images'] ?? [];
        $cover = $images[0] ?? null;
        if ($cover && ($coverPath = $this->image($cover, $item['slug']))) {
            $placeholder = ! $product->image || str_starts_with($product->image, 'images/');
            if ($product->image !== $coverPath && ($placeholder || $this->overwrite)) {
                $product->image = $coverPath;
                $this->stats['covers_set']++;
            }
        }

        if ($product->isDirty() || $isNew) {
            $product->save();
            $this->stats[$isNew ? 'products_created' : 'products_updated']++;
        }

        // Gallery = the remaining images (the item page shows cover + gallery).
        foreach (array_slice($images, 1) as $img) {
            if (! ($path = $this->image($img, $item['slug']))) {
                continue;
            }
            $image = ProductImage::firstOrCreate(
                ['product_id' => $product->id, 'path' => $path],
                ['sort_order' => (int) ProductImage::where('product_id', $product->id)->max('sort_order') + 1]
            );
            if ($image->wasRecentlyCreated) {
                $this->stats['images_added']++;
            }
        }

        foreach ($item['features'] ?? [] as $code => $value) {
            $this->setFeature($product, $code, $value);
        }
        foreach ($item['text_features'] ?? [] as $code => $text) {
            $this->setFeature($product, $code, $text);
        }
    }

    /**
     * Match by slug first; then catch products whose slug was regenerated in /admin
     * from the name (Str::slug('Winson ST10-71') = 'winson-st10-71') or that carry the
     * same name — so the import never creates a near-duplicate of an existing model.
     */
    private function findProduct(array $item): ?Product
    {
        $product = Product::firstWhere('slug', $item['slug'])
            ?? Product::firstWhere('slug', 'winson-'.$item['slug']);
        if ($product) {
            return $product;
        }

        $names = array_filter([$item['name'] ?? null, $item['name_uz'] ?? null]);
        foreach ($names as $name) {
            $match = Product::whereRaw('LOWER(name_uz) = ?', [mb_strtolower($name)])->get()
                ->reject(fn (Product $p) => isset($this->jsonSlugs[$p->slug]));
            if ($match->count() === 1) {
                return $match->first();
            }
        }

        return null;
    }

    /** Assign only empty attributes (or everything when overwriting / creating). */
    private function fill($model, array $values, bool $force = false): void
    {
        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if ($force || $this->overwrite || blank($model->{$key})) {
                $model->{$key} = $value;
            }
        }
    }

    /**
     * Path (on the public disk) of the image file for this entry: an existing
     * {slug}-{n}.{jpg|jpeg|png|webp} placed by hand or by an earlier run, else a fresh
     * download. Null when unavailable (listed in the final warning).
     */
    private function image(array $img, string $slug): ?string
    {
        $base = pathinfo($img['local_file'], PATHINFO_FILENAME);
        $disk = Storage::disk('public');
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if ($disk->exists(self::IMAGE_DIR."/{$base}.{$ext}")) {
                return self::IMAGE_DIR."/{$base}.{$ext}";
            }
        }

        if ($this->download && ! empty($img['url'])) {
            if ($path = $this->downloadImage($img['url'], $base, $slug)) {
                return $path;
            }
        }

        $this->missingImages[] = $img['local_file'];

        return null;
    }

    private function downloadImage(string $url, string $base, string $slug): ?string
    {
        usleep(300_000); // polite: sequential, small pause between requests

        try {
            $response = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; catalog-import)'])
                ->timeout(30)
                ->retry(2, 2000, throw: false) // one retry
                ->get($url);
        } catch (\Throwable $e) {
            $this->warnings[] = "{$slug}: download failed ({$url}): ".$e->getMessage();

            return null;
        }
        if (! $response->successful() || $response->body() === '') {
            $this->warnings[] = "{$slug}: download failed ({$url}): HTTP ".$response->status();

            return null;
        }

        // Trust the bytes, not the URL: only real JPEG/PNG/WebP are stored (never SVG/HTML).
        $tmp = tempnam(sys_get_temp_dir(), 'wsn');
        file_put_contents($tmp, $response->body());
        $info = @getimagesize($tmp);
        @unlink($tmp);
        $ext = $info ? (self::IMAGE_TYPES[$info[2]] ?? null) : null;
        if (! $ext) {
            $this->warnings[] = "{$slug}: {$url} is not a jpg/png/webp image — skipped.";

            return null;
        }

        $path = self::IMAGE_DIR."/{$base}.{$ext}";
        Storage::disk('public')->put($path, $response->body());
        $this->stats['images_downloaded']++;

        return $path;
    }

    /** value: option code | [option codes] | bool | number | text: string or {uz, ru[, en]} */
    private function setFeature(Product $product, string $code, mixed $value): void
    {
        $feature = $this->features[$code] ?? null;
        if (! $feature) {
            $this->warnings[] = "{$product->slug}: unknown feature '{$code}' (run FeatureSeeder first?) — skipped.";

            return;
        }

        $existing = $product->featureValues()->where('feature_id', $feature->id);
        if ($existing->exists()) {
            if (! $this->overwrite) {
                return; // keep what the admin / an earlier run set
            }
            $existing->delete(); // overwrite mode: replace this one feature's value(s)
        }

        $rows = [];
        if ($feature->hasOptions()) {
            foreach ((array) $value as $optionCode) {
                $option = $feature->options->firstWhere('code', $optionCode);
                if (! $option) {
                    $this->warnings[] = "{$product->slug}: {$code} has no option '{$optionCode}' — skipped.";

                    continue;
                }
                $rows[] = ['feature_option_id' => $option->id];
            }
            if ($feature->type === 'select') {
                $rows = array_slice($rows, 0, 1);
            }
        } elseif ($feature->type === 'text') {
            [$uz, $ru] = is_array($value)
                ? [$value['uz'] ?? $value['en'] ?? '', $value['ru'] ?? $value['en'] ?? '']
                : [(string) $value, (string) $value];
            $uz = mb_substr(trim($uz), 0, 500);
            $ru = mb_substr(trim($ru), 0, 500);
            if ($uz !== '' || $ru !== '') {
                $rows[] = ['value_text_uz' => $uz ?: $ru, 'value_text_ru' => $ru ?: $uz];
            }
        } elseif (is_bool($value) || is_numeric($value)) {
            $rows[] = ['value_number' => is_bool($value) ? (int) $value : $value];
        } else {
            $this->warnings[] = "{$product->slug}: {$code} expects a number — got '".json_encode($value)."', skipped.";
        }

        foreach ($rows as $row) {
            $product->featureValues()->create(['feature_id' => $feature->id] + $row);
            $this->stats['feature_values']++;
        }
    }

    private function report(): void
    {
        $out = $this->command;
        if (! $out) {
            return;
        }

        $out->info('Winson import'.($this->overwrite ? ' (overwrite mode)' : '').': '.collect($this->stats)
            ->map(fn ($n, $k) => str_replace('_', ' ', $k).": {$n}")->implode(', '));

        if ($this->missingImages) {
            $missing = array_values(array_unique($this->missingImages));
            $out->warn(count($missing).' image(s) unavailable — not in storage/app/public/'.self::IMAGE_DIR.'/'
                .($this->download ? ' and the download failed' : ' (downloads off: WINSON_IMPORT_DOWNLOAD=0)').':');
            foreach (array_slice($missing, 0, 40) as $file) {
                $out->line("  - {$file}");
            }
            if (count($missing) > 40) {
                $out->line('  … and '.(count($missing) - 40).' more (full list: .claude/data/image-download-list.tsv)');
            }
        }

        foreach (array_unique($this->warnings) as $warning) {
            $out->warn($warning);
        }
    }
}
