<?php

namespace App\Providers;

use App\Models\Article;
use App\Models\Category;
use App\Models\Product;
use App\Support\Seo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One SEO state per request (filled by page views, rendered by the layout).
        $this->app->scoped(Seo::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Named limiters: a plain throttle:N,1 keys by IP only and is SHARED across
        // routes, so e.g. search typing could block a visitor's lead form.
        $byIp = fn (string $name, int $perMinute) => RateLimiter::for($name,
            fn (Request $request) => Limit::perMinute($perMinute)->by($name.'|'.$request->ip()));
        $byIp('search', 60);
        $byIp('admin-login', 10);
        $byIp('tg-session', 30);
        $byIp('uploads', 60);
        $byIp('ai-seo', 10); // admin "✨ AI" SEO button (paid/limited AI calls)
        $byIp('quote', 5);
        // Site chat: one named limiter, separate buckets per action (AI answers cost money).
        RateLimiter::for('chat', function (Request $request) {
            $action = $request->route()?->getName() ?? 'chat';

            return match ($action) {
                'chat.send' => Limit::perMinute(8)->by('chat-send|'.$request->ip()),
                'chat.contact' => Limit::perMinute(3)->by('chat-contact|'.$request->ip()),
                default => Limit::perMinute(30)->by('chat-history|'.$request->ip()),
            };
        });
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by('mcp|'.sha1((string) $request->bearerToken())));

        // Short names stored in page_views.subject_type.
        Relation::morphMap([
            'product' => Product::class,
            'category' => Category::class,
            'article' => Article::class,
        ]);
    }
}
