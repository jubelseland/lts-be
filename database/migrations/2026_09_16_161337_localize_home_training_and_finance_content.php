<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $fields = [
            'home_banners' => ['description'],
            'training_schedule_templates' => ['training_focus', 'training_focus_description'],
            'training_sessions' => ['training_focus', 'training_focus_description', 'notes'],
            'finance_bills' => ['title', 'notes'],
        ];

        foreach ($fields as $table => $columns) {
            DB::table($table)->select(array_merge(['id'], $columns))->orderBy('id')->each(function (object $record) use ($table, $columns): void {
                $values = [];

                foreach ($columns as $column) {
                    $values[$column] = $this->jsonValue($record->{$column});
                }

                DB::table($table)->where('id', $record->id)->update($values);
            });
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach ($fields as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} TYPE json USING {$column}::json");
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $fields = [
            'home_banners' => ['description'],
            'training_schedule_templates' => ['training_focus', 'training_focus_description'],
            'training_sessions' => ['training_focus', 'training_focus_description', 'notes'],
            'finance_bills' => ['title', 'notes'],
        ];

        foreach ($fields as $table => $columns) {
            DB::table($table)->select(array_merge(['id'], $columns))->orderBy('id')->each(function (object $record) use ($table, $columns): void {
                $values = [];

                foreach ($columns as $column) {
                    $decoded = is_string($record->{$column}) ? json_decode($record->{$column}, true) : null;
                    $values[$column] = is_array($decoded) ? ($decoded['id'] ?? null) : $record->{$column};
                }

                DB::table($table)->where('id', $record->id)->update($values);
            });
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            Schema::table('home_banners', function (Blueprint $table): void {
                $table->text('description')->nullable()->change();
            });
            Schema::table('training_schedule_templates', function (Blueprint $table): void {
                $table->string('training_focus', 150)->nullable()->change();
                $table->text('training_focus_description')->nullable()->change();
            });
            Schema::table('training_sessions', function (Blueprint $table): void {
                $table->string('training_focus', 150)->nullable()->change();
                $table->text('training_focus_description')->nullable()->change();
                $table->text('notes')->nullable()->change();
            });
            Schema::table('finance_bills', function (Blueprint $table): void {
                $table->string('title', 200)->change();
                $table->text('notes')->nullable()->change();
            });
        }
    }

    private function jsonValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $decoded = is_string($value) ? json_decode($value, true) : null;

        if (is_array($decoded) && array_key_exists('id', $decoded)) {
            return json_encode([
                'id' => $decoded['id'] ?? null,
                'en' => $decoded['en'] ?? $decoded['id'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return json_encode(['id' => (string) $value, 'en' => (string) $value], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
};
