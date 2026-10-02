<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createCommunication();
    }

    public function down(): void
    {
        foreach ([
            'user_push_tokens',
            'notifications',
            'announcement_targets',
            'announcements',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createCommunication(): void
    {
        Schema::create('announcements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title_indonesian', 255);
            $table->text('content_indonesian');
            $table->string('title_english', 255);
            $table->text('content_english');
            $table->string('attachment_path', 255)->nullable();
            $table->string('status', 20);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'status', 'published_at']);
        });

        Schema::create('announcement_targets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $table->string('target_type', 30);
            $table->uuid('target_id')->nullable();
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'target_type', 'target_id']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 100);
            $table->string('title_indonesian', 255);
            $table->text('message_indonesian');
            $table->string('title_english', 255);
            $table->text('message_english');
            $table->jsonb('data')->nullable();
            $table->string('source_type', 100)->nullable();
            $table->uuid('source_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'user_id', 'read_at']);
        });

        Schema::create('user_push_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // MySQL cannot build a unique key on a TEXT column without a prefix length.
            $table->string('token', 255)->unique();
            $table->string('platform', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'user_id', 'is_active']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
