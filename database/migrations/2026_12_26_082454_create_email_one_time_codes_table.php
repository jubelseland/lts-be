<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_one_time_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('purpose', 40);
            $table->string('email', 150);
            $table->string('code_hash');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['purpose', 'email', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_one_time_codes');
    }
};
