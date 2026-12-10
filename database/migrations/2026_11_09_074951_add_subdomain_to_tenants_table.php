<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable()->after('slug');
        });

        DB::table('tenants')->orderBy('id')->select(['id', 'slug'])->chunk(100, function ($tenants): void {
            foreach ($tenants as $tenant) {
                $subdomain = Str::slug((string) $tenant->slug) ?: 'ssb';
                if (in_array($subdomain, ['admin', 'api', 'app', 'assets', 'auth', 'billing', 'cdn', 'dashboard', 'ftp', 'help', 'lts', 'mail', 'media', 'ns1', 'ns2', 'portal', 'status', 'static', 'support', 'www'], true)) {
                    $subdomain = 'ssb-' . $subdomain;
                }

                $base = substr($subdomain, 0, 55);
                $candidate = $base;
                $suffix = 2;

                while (DB::table('tenants')->where('subdomain', $candidate)->exists()) {
                    $candidate = substr($base, 0, 62 - strlen((string) $suffix)) . '-' . $suffix;
                    $suffix++;
                }

                DB::table('tenants')->where('id', $tenant->id)->update(['subdomain' => $candidate]);
            }
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable(false)->change();
            $table->unique('subdomain');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['subdomain']);
            $table->dropColumn('subdomain');
        });
    }
};
