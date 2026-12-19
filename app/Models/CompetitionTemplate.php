<?php

namespace App\Models;

use App\Enums\CompetitionTemplateFormat;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionTemplate extends Model
{
    use HasFactory;
    use HasUuids;

    public const CUP_SINGLE_MATCH = 'cup_single_match';

    public const CUP_HOME_AWAY = 'cup_home_away';

    public const LEAGUE_SINGLE_ROUND = 'league_single_round';

    public const LEAGUE_HOME_AWAY = 'league_home_away';

    protected $fillable = ['key', 'name', 'format', 'description', 'is_active'];

    protected function casts(): array
    {
        return [
            'format' => CompetitionTemplateFormat::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * The active template for a match format, preferring the built-in templates over custom ones.
     */
    public static function activeForFormat(CompetitionTemplateFormat $format): ?self
    {
        $builtInKeys = [self::CUP_SINGLE_MATCH, self::CUP_HOME_AWAY, self::LEAGUE_SINGLE_ROUND, self::LEAGUE_HOME_AWAY];

        $templates = self::query()
            ->where('format', $format->value)
            ->where('is_active', true)
            ->orderBy('created_at')
            ->get();

        return $templates->first(fn (self $template): bool => in_array($template->key, $builtInKeys, true))
            ?? $templates->first();
    }

    /** @return HasMany<CompetitionCategory, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(CompetitionCategory::class, 'competition_template_id');
    }

    /** @return HasMany<CompetitionBracket, $this> */
    public function brackets(): HasMany
    {
        return $this->hasMany(CompetitionBracket::class, 'competition_template_id');
    }
}
