<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_articles', function (Blueprint $table): void {
            $table->string('author_display_name', 180)->nullable()->after('author_id');
            $table->string('author_role', 180)->nullable()->after('author_display_name');
            $table->text('hero_caption')->nullable()->after('hero_alt_text');
            $table->json('stats')->nullable()->after('hero_caption');
            $table->json('key_takeaways')->nullable()->after('stats');
            $table->json('content_sections')->nullable()->after('key_takeaways');
            $table->json('tags')->nullable()->after('content_sections');
        });
    }

    public function down(): void
    {
        Schema::table('news_articles', function (Blueprint $table): void {
            $table->dropColumn([
                'author_display_name', 'author_role', 'hero_caption', 'stats', 'key_takeaways', 'content_sections', 'tags',
            ]);
        });
    }
};
