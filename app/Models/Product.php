<?php

namespace App\Models;

use App\Models\Concerns\HasSeoFields;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasSeoFields;

    protected static function booted(): void
    {
        // Content changed → the cached sitemap is stale.
        static::saved(fn () => \Illuminate\Support\Facades\Cache::forget(\App\Http\Controllers\SeoController::SITEMAP_CACHE));
        static::deleted(fn () => \Illuminate\Support\Facades\Cache::forget(\App\Http\Controllers\SeoController::SITEMAP_CACHE));
    }

    protected $fillable = [
        'category_id', 'slug', 'name_uz', 'name_ru',
        'description_uz', 'description_ru', 'image', 'sort_order',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Structured characteristics (Feature definitions + chosen options/numbers). */
    public function featureValues(): HasMany
    {
        return $this->hasMany(FeatureValue::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    /**
     * "Similar models" on the item page: other products of the same category first,
     * topped up from other categories (most categories are small). Shuffled with a
     * seed of product + today's date — varied, but stable for a day, so crawlers
     * don't see the internal links change on every visit. No admin curation.
     */
    public function similar(int $limit = 4): \Illuminate\Support\Collection
    {
        $seed = $this->id.'|'.now()->toDateString();
        $shuffle = fn ($products) => $products->sortBy(fn (Product $p) => md5($seed.'|'.$p->id))->values();
        $others = Product::with('category')->whereKeyNot($this->id)->get();

        return $shuffle($others->where('category_id', $this->category_id))
            ->concat($shuffle($others->where('category_id', '!=', $this->category_id)))
            ->take($limit)
            ->values();
    }

    protected function name(): Attribute
    {
        return Attribute::get(
            fn () => app()->getLocale() === 'ru' ? $this->name_ru : $this->name_uz
        );
    }

    protected function description(): Attribute
    {
        return Attribute::get(
            fn () => app()->getLocale() === 'ru' ? $this->description_ru : $this->description_uz
        );
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(function () {
            if ($this->image) {
                return str_starts_with($this->image, 'images/')
                    ? asset($this->image)
                    : Storage::disk('public')->url($this->image);
            }

            return $this->category?->image_url;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Public page views (see TrackPageView). */
    public function views(): MorphMany
    {
        return $this->morphMany(PageView::class, 'subject');
    }
}
