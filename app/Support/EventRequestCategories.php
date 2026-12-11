<?php

namespace App\Support;

final class EventRequestCategories
{
    public const ALL = [
        'Academic',
        'Cultural',
        'Sports',
        'Seminar / Workshop',
        'Conference',
        'Community Engagement',
        'Meeting',
        'Other',
    ];

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        $categories = app(SystemSettings::class)->get('events.categories', self::ALL);

        return is_array($categories) && $categories !== [] ? $categories : self::ALL;
    }
}
