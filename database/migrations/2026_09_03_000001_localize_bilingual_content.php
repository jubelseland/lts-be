<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table): void {
            $table->json('title')->nullable();
            $table->json('content')->nullable();
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->json('title')->nullable();
            $table->json('message')->nullable();
        });

        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->json('name')->nullable();
        });

        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->json('name')->nullable();
            $table->json('description')->nullable();
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->json('product_name_snapshot')->nullable();
        });

        $this->migrateAnnouncements();
        $this->migrateNotifications();
        $this->migrateMarketplace();

        Schema::table('announcements', function (Blueprint $table): void {
            $table->dropColumn(['title_indonesian', 'content_indonesian', 'title_english', 'content_english']);
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropColumn(['title_indonesian', 'message_indonesian', 'title_english', 'message_english']);
        });

        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->dropColumn(['name_indonesian', 'name_english']);
        });

        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->dropColumn(['name_indonesian', 'name_english', 'description_indonesian', 'description_english']);
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->dropColumn(['product_name_indonesian_snapshot', 'product_name_english_snapshot']);
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table): void {
            $table->string('title_indonesian', 255)->nullable();
            $table->text('content_indonesian')->nullable();
            $table->string('title_english', 255)->nullable();
            $table->text('content_english')->nullable();
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->string('title_indonesian', 255)->nullable();
            $table->text('message_indonesian')->nullable();
            $table->string('title_english', 255)->nullable();
            $table->text('message_english')->nullable();
        });

        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->string('name_indonesian', 150)->nullable();
            $table->string('name_english', 150)->nullable();
        });

        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->string('name_indonesian', 200)->nullable();
            $table->string('name_english', 200)->nullable();
            $table->text('description_indonesian')->nullable();
            $table->text('description_english')->nullable();
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->string('product_name_indonesian_snapshot', 200)->nullable();
            $table->string('product_name_english_snapshot', 200)->nullable();
        });

        $this->restoreLegacyColumns();

        Schema::table('announcements', function (Blueprint $table): void {
            $table->dropColumn(['title', 'content']);
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropColumn(['title', 'message']);
        });

        Schema::table('marketplace_categories', function (Blueprint $table): void {
            $table->dropColumn('name');
        });

        Schema::table('marketplace_products', function (Blueprint $table): void {
            $table->dropColumn(['name', 'description']);
        });

        Schema::table('marketplace_order_items', function (Blueprint $table): void {
            $table->dropColumn('product_name_snapshot');
        });
    }

    private function migrateAnnouncements(): void
    {
        DB::table('announcements')->select(['id', 'title_indonesian', 'content_indonesian', 'title_english', 'content_english'])->orderBy('id')->each(function (object $row): void {
            DB::table('announcements')->where('id', $row->id)->update([
                'title' => $this->jsonValue($row->title_indonesian, $row->title_english),
                'content' => $this->jsonValue($row->content_indonesian, $row->content_english),
            ]);
        });
    }

    private function migrateNotifications(): void
    {
        DB::table('notifications')->select(['id', 'title_indonesian', 'message_indonesian', 'title_english', 'message_english'])->orderBy('id')->each(function (object $row): void {
            DB::table('notifications')->where('id', $row->id)->update([
                'title' => $this->jsonValue($row->title_indonesian, $row->title_english),
                'message' => $this->jsonValue($row->message_indonesian, $row->message_english),
            ]);
        });
    }

    private function migrateMarketplace(): void
    {
        DB::table('marketplace_categories')->select(['id', 'name_indonesian', 'name_english'])->orderBy('id')->each(function (object $row): void {
            DB::table('marketplace_categories')->where('id', $row->id)->update([
                'name' => $this->jsonValue($row->name_indonesian, $row->name_english),
            ]);
        });

        DB::table('marketplace_products')->select(['id', 'name_indonesian', 'name_english', 'description_indonesian', 'description_english'])->orderBy('id')->each(function (object $row): void {
            DB::table('marketplace_products')->where('id', $row->id)->update([
                'name' => $this->jsonValue($row->name_indonesian, $row->name_english),
                'description' => $this->jsonValue($row->description_indonesian, $row->description_english),
            ]);
        });

        DB::table('marketplace_order_items')->select(['id', 'product_name_indonesian_snapshot', 'product_name_english_snapshot'])->orderBy('id')->each(function (object $row): void {
            DB::table('marketplace_order_items')->where('id', $row->id)->update([
                'product_name_snapshot' => $this->jsonValue($row->product_name_indonesian_snapshot, $row->product_name_english_snapshot),
            ]);
        });
    }

    private function restoreLegacyColumns(): void
    {
        DB::table('announcements')->select(['id', 'title', 'content'])->orderBy('id')->each(function (object $row): void {
            $title = $this->decodeValue($row->title);
            $content = $this->decodeValue($row->content);
            DB::table('announcements')->where('id', $row->id)->update([
                'title_indonesian' => $title['id'],
                'title_english' => $title['en'],
                'content_indonesian' => $content['id'],
                'content_english' => $content['en'],
            ]);
        });

        DB::table('notifications')->select(['id', 'title', 'message'])->orderBy('id')->each(function (object $row): void {
            $title = $this->decodeValue($row->title);
            $message = $this->decodeValue($row->message);
            DB::table('notifications')->where('id', $row->id)->update([
                'title_indonesian' => $title['id'],
                'title_english' => $title['en'],
                'message_indonesian' => $message['id'],
                'message_english' => $message['en'],
            ]);
        });

        DB::table('marketplace_categories')->select(['id', 'name'])->orderBy('id')->each(function (object $row): void {
            $name = $this->decodeValue($row->name);
            DB::table('marketplace_categories')->where('id', $row->id)->update(['name_indonesian' => $name['id'], 'name_english' => $name['en']]);
        });

        DB::table('marketplace_products')->select(['id', 'name', 'description'])->orderBy('id')->each(function (object $row): void {
            $name = $this->decodeValue($row->name);
            $description = $this->decodeValue($row->description);
            DB::table('marketplace_products')->where('id', $row->id)->update([
                'name_indonesian' => $name['id'],
                'name_english' => $name['en'],
                'description_indonesian' => $description['id'],
                'description_english' => $description['en'],
            ]);
        });

        DB::table('marketplace_order_items')->select(['id', 'product_name_snapshot'])->orderBy('id')->each(function (object $row): void {
            $name = $this->decodeValue($row->product_name_snapshot);
            DB::table('marketplace_order_items')->where('id', $row->id)->update(['product_name_indonesian_snapshot' => $name['id'], 'product_name_english_snapshot' => $name['en']]);
        });
    }

    private function jsonValue(?string $indonesian, ?string $english): string
    {
        return json_encode(['id' => $indonesian, 'en' => $english], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array{id: ?string, en: ?string} */
    private function decodeValue(?string $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded)
            ? ['id' => isset($decoded['id']) ? (string) $decoded['id'] : null, 'en' => isset($decoded['en']) ? (string) $decoded['en'] : null]
            : ['id' => $value, 'en' => $value];
    }
};
