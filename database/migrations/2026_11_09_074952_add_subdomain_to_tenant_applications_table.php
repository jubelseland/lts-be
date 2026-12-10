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
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable()->after('academy_name');
        });

        DB::table('tenant_applications')->orderBy('created_at')->orderBy('id')
            ->select(['id', 'academy_name', 'status'])
            ->chunk(100, function ($applications): void {
                foreach ($applications as $application) {
                    $base = Str::slug((string) $application->academy_name) ?: 'ssb';
                    if (in_array($base, ['admin', 'api', 'app', 'assets', 'auth', 'billing', 'cdn', 'dashboard', 'ftp', 'help', 'lts', 'mail', 'media', 'ns1', 'ns2', 'portal', 'status', 'static', 'support', 'www'], true)) {
                        $base = 'ssb-' . $base;
                    }
                    $base = substr($base, 0, 55);
                    $candidate = $base;
                    $suffix = 2;

                    while (DB::table('tenants')->where('subdomain', $candidate)->exists()
                        || ($application->status !== 'rejected'
                            && DB::table('tenant_applications')
                                ->where('subdomain', $candidate)
                                ->whereIn('status', ['pending', 'approved'])
                                ->exists())) {
                        $candidate = substr($base, 0, 62 - strlen((string) $suffix)) . '-' . $suffix;
                        $suffix++;
                    }

                    DB::table('tenant_applications')->where('id', $application->id)->update(['subdomain' => $candidate]);
                }
            });

        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->string('subdomain', 63)->nullable(false)->change();
            $table->index(['subdomain', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropIndex(['subdomain', 'status']);
            $table->dropColumn('subdomain');
        });
    }
};
