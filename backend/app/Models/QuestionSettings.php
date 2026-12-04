<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuestionSettings extends Model
{
    use HasFactory;

    protected $fillable = [
        'easy_threshold_percentage',
        'medium_threshold_percentage',
        'auto_suggest_difficulty',
    ];

    protected $casts = [
        'auto_suggest_difficulty' => 'boolean',
    ];

    /**
     * Get the singleton instance of question settings.
     * Creates one if it doesn't exist.
     */
    public static function instance(): self
    {
        $instance = static::first();

        if (!$instance) {
            $instance = static::create([
                'easy_threshold_percentage' => 70,
                'medium_threshold_percentage' => 40,
                'auto_suggest_difficulty' => false,
            ]);
        }

        return $instance;
    }

    /**
     * Prevent multiple instances from being created.
     */
    public static function create(array $attributes = []): self
    {
        if (static::count() > 0) {
            throw new \RuntimeException('Only one QuestionSettings instance is allowed. Use update() instead.');
        }

        return parent::create($attributes);
    }
}
