<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Medalla mensual obtenida por un colaborador en una categoría de desempeño.
 */
class PerformanceAward extends Model
{
    public const POSITION_GOLD = 1;
    public const POSITION_SILVER = 2;
    public const POSITION_BRONZE = 3;

    protected $fillable = [
        'user_id',
        'user_name',
        'category',
        'year',
        'month',
        'position',
        'points',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'position' => 'integer',
        'points' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function medalKey(): string
    {
        return match ($this->position) {
            self::POSITION_GOLD => 'gold',
            self::POSITION_SILVER => 'silver',
            self::POSITION_BRONZE => 'bronze',
            default => 'bronze',
        };
    }

    public function periodKey(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }
}
