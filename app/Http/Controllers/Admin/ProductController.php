<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\StoresImages;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Feature;
use App\Models\Product;
use App\Support\AiAssistant;
use App\Support\FeatureTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use StoresImages;

    public function index(Request $request)
    {
        $categories = Category::orderBy('sort_order')->get();

        $products = Product::with('category')
            ->withCount(['views as views_30d' => fn ($q) => $q->since(30), 'featureValues'])
            ->when($request->integer('category'), fn ($q, $id) => $q->where('category_id', $id))
            ->orderBy('category_id')
            ->orderBy('sort_order')
            ->get();

        return view('admin.products.index', compact('products', 'categories'));
    }

    /**
     * "✨ AI" button in the product's SEO card: meta title/description (uz/ru)
     * from the form's CURRENT (possibly unsaved) name, description, category and
     * characteristics. Only returns suggestions — the admin reviews and saves.
     */
    public function seoSuggest(Request $request, AiAssistant $ai)
    {
        if (! AiAssistant::seoAvailable()) {
            return response()->json(['ok' => false, 'message' => __('admin.seo.ai_unavailable')], 503);
        }

        $data = $request->validate([
            'name_uz' => ['required', 'string', 'max:255'],
            'name_ru' => ['required', 'string', 'max:255'],
            'description_uz' => ['nullable', 'string', 'max:5000'],
            'description_ru' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer'],
            'features' => ['nullable', 'array'],
        ]);

        // Characteristics as on the item page, built from the form input (unsaved edits count).
        $draft = new Product;
        $draft->setRelation('featureValues', $this->draftFeatureValues($data['features'] ?? []));
        app()->setLocale('ru');
        $specs = FeatureTable::for($draft)->flatten(1)->map(fn ($r) => $r[0]->name.': '.$r[1])->implode('; ');
        app()->setLocale(config('app.default_locale'));

        $category = Category::find($data['category_id'] ?? null);
        $meta = $ai->seoMeta($data + [
            'category_uz' => $category?->name_uz,
            'category_ru' => $category?->name_ru,
            'specs' => $specs,
        ]);

        return $meta
            ? response()->json(['ok' => true, 'fields' => $meta])
            : response()->json(['ok' => false, 'message' => __('admin.seo.ai_error')], 502);
    }

    /**
     * Drag-and-drop order from the product list: ids of ONE category in their new
     * order → sort_order 1…n (that's the order on the public catalog pages).
     */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $products = Product::whereIn('id', $data['ids'])->get(['id', 'category_id'])->keyBy('id');
        if ($products->count() !== count($data['ids']) || $products->pluck('category_id')->unique()->count() !== 1) {
            return response()->json(['ok' => false], 422); // unknown ids or mixed categories
        }

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $i => $id) {
                Product::whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });

        return response()->json(['ok' => true]);
    }

    public function create(Request $request)
    {
        $product = new Product(['category_id' => $request->integer('category') ?: null]);

        return view('admin.products.form', $this->formData($product));
    }

    public function store(Request $request)
    {
        $product = $this->save($request, new Product);

        return redirect()->route('admin.products.edit', $product)->with('status', __('admin.common.saved'));
    }

    public function edit(Product $product)
    {
        $product->load('images', 'featureValues');

        return view('admin.products.form', $this->formData($product));
    }

    public function update(Request $request, Product $product)
    {
        $this->save($request, $product);

        return redirect()->route('admin.products.edit', $product)->with('status', __('admin.common.saved'));
    }

    public function destroy(Product $product)
    {
        $this->deleteImage($product->image);
        $product->images->each(fn ($image) => $this->deleteImage($image->path));
        $product->delete();

        return redirect()->route('admin.products.index')->with('status', __('admin.common.deleted'));
    }

    private function formData(Product $product): array
    {
        return [
            'product' => $product,
            'categories' => Category::orderBy('sort_order')->get(),
            'features' => Feature::with('options')->orderBy('sort_order')->get()
                ->groupBy('group')
                ->sortBy(fn ($rows, $group) => array_search($group, Feature::GROUPS, true)),
        ];
    }

    private function save(Request $request, Product $product): Product
    {
        // Slug: built from the Uzbek name for a new product; an existing one keeps its URL
        // unless the admin pressed ↻ (regenerate_slug=1). Never typed by hand.
        $request->merge(['slug' => ! $product->exists || $request->boolean('regenerate_slug')
            ? $this->uniqueSlug((string) $request->input('name_uz'), $product)
            : $product->slug]);

        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'slug' => ['required', 'alpha_dash', 'max:100', Rule::unique('products')->ignore($product)],
            'name_uz' => ['required', 'string', 'max:255'],
            'name_ru' => ['required', 'string', 'max:255'],
            'description_uz' => ['nullable', 'string', 'max:5000'],
            'description_ru' => ['nullable', 'string', 'max:5000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable'],
            'features.*.uz' => ['nullable', 'string', 'max:500'],
            'features.*.ru' => ['nullable', 'string', 'max:500'],
            'meta_title_uz' => ['nullable', 'string', 'max:255'],
            'meta_title_ru' => ['nullable', 'string', 'max:255'],
            'meta_description_uz' => ['nullable', 'string', 'max:500'],
            'meta_description_ru' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'gallery' => ['nullable', 'array'],
            'gallery.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
        ]);

        return DB::transaction(function () use ($request, $product, $data) {
            $fields = collect($data)->only([
                'category_id', 'slug', 'name_uz', 'name_ru',
                'description_uz', 'description_ru',
                'meta_title_uz', 'meta_title_ru', 'meta_description_uz', 'meta_description_ru',
            ])->all();

            if ($request->hasFile('image')) {
                $fields['image'] = $this->storeImage($request->file('image'), 'products', $product->image);
            }

            $product->fill($fields);
            // Order is set by drag-and-drop in the list; new products (or ones moved to
            // another category) go to the end of their category.
            if (! $product->exists || $product->isDirty('category_id')) {
                $product->sort_order = (int) Product::where('category_id', $product->category_id)->max('sort_order') + 1;
            }
            $product->save();

            $product->images()
                ->whereIn('id', $data['remove_images'] ?? [])
                ->get()
                ->each(function ($image) {
                    $this->deleteImage($image->path);
                    $image->delete();
                });

            $next = (int) $product->images()->max('sort_order') + 1;
            foreach ($request->file('gallery', []) as $file) {
                $product->images()->create([
                    'path' => $file->store('products/gallery', 'public'),
                    'sort_order' => $next++,
                ]);
            }

            $this->syncFeatures($product, $data['features'] ?? []);

            return $product;
        });
    }

    /** "Winson WNL-7000G" → winson-wnl-7000g; taken by another product → -2, -3, … */
    private function uniqueSlug(string $name, Product $product): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 90, ''), '-') ?: 'product';
        $slug = $base;
        for ($i = 2; Product::where('slug', $slug)->when($product->exists, fn ($q) => $q->whereKeyNot($product->id))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Replace the product's characteristics with the submitted ones. Option ids
     * must belong to their feature and numbers must be numeric; anything else
     * is ignored rather than stored.
     */
    private function syncFeatures(Product $product, array $input): void
    {
        $product->featureValues()->delete();
        $product->featureValues()->createMany($this->featureRows($input));
    }

    /** Unsaved FeatureValue models (with feature/option relations) for the AI SEO prompt. */
    private function draftFeatureValues(array $input): \Illuminate\Database\Eloquent\Collection
    {
        $features = Feature::with('options')->whereIn('id', array_keys($input))->get()->keyBy('id');

        return new \Illuminate\Database\Eloquent\Collection(array_map(function ($row) use ($features) {
            $value = new \App\Models\FeatureValue($row);
            $feature = $features[$row['feature_id']];
            $value->setRelation('feature', $feature);
            $value->setRelation('option', $row['feature_option_id'] ? $feature->options->firstWhere('id', $row['feature_option_id']) : null);

            return $value;
        }, $this->featureRows($input)));
    }

    /** Submitted characteristics → feature_values rows (invalid input is dropped). */
    private function featureRows(array $input): array
    {
        $features = Feature::with('options')->whereIn('id', array_keys($input))->get()->keyBy('id');
        $rows = [];

        foreach ($input as $featureId => $value) {
            $feature = $features[$featureId] ?? null;
            if (! $feature || $value === null || $value === '' || $value === []) {
                continue;
            }

            if ($feature->hasOptions()) {
                $validIds = $feature->options->pluck('id')->map(fn ($id) => (string) $id)->all();
                $picked = array_intersect(array_map('strval', (array) $value), $validIds);
                if ($feature->type === 'select') {
                    $picked = array_slice($picked, 0, 1);
                }
                foreach ($picked as $optionId) {
                    $rows[] = ['feature_id' => $feature->id, 'feature_option_id' => (int) $optionId, 'value_number' => null];
                }
            } elseif ($feature->type === 'boolean') {
                if (in_array((string) $value, ['0', '1'], true)) {
                    $rows[] = ['feature_id' => $feature->id, 'feature_option_id' => null, 'value_number' => (int) $value];
                }
            } elseif ($feature->type === 'text') {
                // One language may be left empty: it falls back to the other one.
                $uz = trim((string) ($value['uz'] ?? ''));
                $ru = trim((string) ($value['ru'] ?? ''));
                if ($uz !== '' || $ru !== '') {
                    $rows[] = ['feature_id' => $feature->id, 'feature_option_id' => null, 'value_number' => null, 'value_text_uz' => $uz ?: $ru, 'value_text_ru' => $ru ?: $uz];
                }
            } elseif (is_numeric($value)) {
                $rows[] = ['feature_id' => $feature->id, 'feature_option_id' => null, 'value_number' => (float) $value];
            }
        }

        return $rows;
    }
}
