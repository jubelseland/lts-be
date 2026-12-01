<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_article_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('news_article_id')->constrained()->cascadeOnDelete();
            $table->char('visitor_hash', 64);
            $table->timestampTz('viewed_at');
            $table->timestamps();
            $table->index(['news_article_id', 'viewed_at']);
            $table->index(['news_article_id', 'visitor_hash', 'viewed_at'], 'news_article_views_dedup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_article_views');
    }
};
