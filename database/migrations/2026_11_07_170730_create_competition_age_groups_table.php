<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $categories = DB::table('competition_categories')->select(['id', 'name', 'code'])->orderBy('id')->get()
            ->map(function (object $category): object {
                preg_match('/\bU[\s-]*(\d{1,2})\b|\b(?:usia|umur)\s*(\d{1,2})\b|\b(\d{1,2})\s*tahun\b/i', $category->name, $matches);
                $ageValue = $matches[1] ?? $matches[2] ?? $matches[3] ?? null;
                $age = $ageValue === null ? null : (int) $ageValue;

                if ($age === null || $age < 1 || $age > 99) {
                    throw new RuntimeException("Competition category [{$category->id}] must include a numeric age before the age-group migration can run.");
                }

                $category->age = $age;

                return $category;
            });

        Schema::create('competition_age_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->unsignedSmallInteger('age')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->foreignUuid('competition_age_group_id')->nullable()->after('competition_id')
                ->constrained('competition_age_groups')->restrictOnDelete();
        });

        $ageGroupsByAge = [];

        foreach ($categories as $category) {
            $age = (int) $category->age;

            if (! isset($ageGroupsByAge[$age])) {
                $ageGroupId = (string) Str::uuid();
                DB::table('competition_age_groups')->insert([
                    'id' => $ageGroupId,
                    'name' => $category->name,
                    'age' => $age,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $ageGroupsByAge[$age] = $ageGroupId;
            }

            DB::table('competition_categories')->where('id', $category->id)->update([
                'competition_age_group_id' => $ageGroupsByAge[$age],
                'name' => DB::table('competition_age_groups')->where('id', $ageGroupsByAge[$age])->value('name'),
                'code' => filled($category->code) ? $category->code : 'U' . $age,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('competition_age_group_id');
        });

        Schema::dropIfExists('competition_age_groups');
    }
};
