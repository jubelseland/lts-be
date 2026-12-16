<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

return new class extends Migration
{
    private const OLD_MODEL = 'App\\Models\\Sponsor';

    private const NEW_MODEL = 'App\\Models\\EcosystemPartner';

    private const OLD_PERMISSION = 'cms.sponsors.manage';

    private const NEW_PERMISSION = 'cms.ecosystem-partners.manage';

    public function up(): void
    {
        $sectionOnlyIds = DB::table('sponsors')->where('show_in_ecosystem_strip', false)->pluck('id');

        Media::query()
            ->where('model_type', self::OLD_MODEL)
            ->whereIn('model_id', $sectionOnlyIds)
            ->get()
            ->each(fn (Media $media): ?bool => $media->delete());

        DB::table('sponsors')->whereIn('id', $sectionOnlyIds)->delete();

        Schema::table('sponsors', function (Blueprint $table): void {
            $table->dropColumn(['description', 'website_url', 'show_in_ecosystem_strip', 'show_in_sponsors_section']);
        });

        Schema::rename('sponsors', 'ecosystem_partners');

        DB::table('media')->where('model_type', self::OLD_MODEL)->update(['model_type' => self::NEW_MODEL]);

        $this->renamePermission(self::OLD_PERMISSION, self::NEW_PERMISSION, 'Manage ecosystem partners');
    }

    public function down(): void
    {
        $this->renamePermission(self::NEW_PERMISSION, self::OLD_PERMISSION, 'Manage sponsors');

        DB::table('media')->where('model_type', self::NEW_MODEL)->update(['model_type' => self::OLD_MODEL]);

        Schema::rename('ecosystem_partners', 'sponsors');

        Schema::table('sponsors', function (Blueprint $table): void {
            $table->string('website_url', 2048)->nullable()->after('name');
            $table->text('description')->nullable()->after('website_url');
            $table->boolean('show_in_ecosystem_strip')->default(false)->after('is_active');
            $table->boolean('show_in_sponsors_section')->default(true)->after('show_in_ecosystem_strip');
        });

        DB::table('sponsors')->update(['show_in_ecosystem_strip' => true, 'show_in_sponsors_section' => false]);
    }

    private function renamePermission(string $from, string $to, string $label): void
    {
        $fromId = DB::table('lts_permissions')->where('key', $from)->value('id');

        if ($fromId === null) {
            return;
        }

        if (DB::table('lts_permissions')->where('key', $to)->exists()) {
            DB::table('lts_role_permissions')->where('lts_permission_id', $fromId)->delete();
            DB::table('lts_permissions')->where('id', $fromId)->delete();

            return;
        }

        DB::table('lts_permissions')->where('id', $fromId)->update(['key' => $to, 'label' => $label, 'description' => $label]);
    }
};
