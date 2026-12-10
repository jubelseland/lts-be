<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('slug', 220)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('is_active');
        });

        Schema::create('news_articles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('news_category_id')->constrained('news_categories')->restrictOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->string('title', 220);
            $table->string('slug', 220)->unique();
            $table->text('excerpt')->nullable();
            $table->json('content')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->string('hero_alt_text', 255)->nullable();
            $table->string('seo_title', 220)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
            $table->index('news_category_id');
        });

        Schema::create('pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 220);
            $table->string('slug', 220)->unique();
            $table->text('excerpt')->nullable();
            $table->json('content')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->string('seo_title', 220)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });

        Schema::create('banners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 220)->nullable();
            $table->text('subtitle')->nullable();
            $table->string('alt_text', 255);
            $table->string('cta_label', 120)->nullable();
            $table->string('cta_url', 2048)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('galleries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 220);
            $table->string('slug', 220)->unique();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });

        Schema::create('gallery_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('gallery_id')->constrained('galleries')->restrictOnDelete();
            $table->string('alt_text', 255);
            $table->text('caption')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['gallery_id', 'sort_order']);
        });

        Schema::create('sponsors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 180);
            $table->string('website_url', 2048)->nullable();
            $table->text('description')->nullable();
            $table->string('alt_text', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
            $table->index(['starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsors');
        Schema::dropIfExists('gallery_items');
        Schema::dropIfExists('galleries');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('news_articles');
        Schema::dropIfExists('news_categories');
    }
};
