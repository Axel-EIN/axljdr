<?php

namespace App\Entity;

final class Ambience
{
    public const DAWN = 'dawn';
    public const DAY = 'day';
    public const DUSK = 'dusk';
    public const NIGHT = 'night';

    public const RAIN = 'rain';
    public const SNOW = 'snow';
    public const MIST = 'mist';
    public const PETALS = 'petals';
    public const EMBERS = 'embers';
    public const FIRE = 'fire';

    public const TIMES = [
        self::DAWN => 'Aube',
        self::DAY => 'Jour',
        self::DUSK => 'Crépuscule',
        self::NIGHT => 'Nuit',
    ];

    public const TIME_CHOICES = ['' => 'Aucun'] + self::TIMES;

    public const TIME_ICONS = [
        self::DAWN => 'fa-cloud-sun',
        self::DAY => 'fa-sun',
        self::DUSK => 'fa-cloud-moon',
        self::NIGHT => 'fa-moon',
    ];

    public const WEATHERS = [
        self::RAIN => 'Pluie',
        self::SNOW => 'Neige',
        self::MIST => 'Brume',
        self::PETALS => 'Pétales',
        self::EMBERS => 'Braises',
        self::FIRE => 'Incendie',
    ];

    public const WEATHER_CHOICES = ['' => 'Aucune'] + self::WEATHERS;

    public const WEATHER_ICONS = [
        self::RAIN => 'fa-cloud-rain',
        self::SNOW => 'fa-snowflake',
        self::MIST => 'fa-smog',
        self::PETALS => 'fa-spa',
        self::EMBERS => 'fa-fire-flame-simple',
        self::FIRE => 'fa-fire',
    ];

    public const CANVAS_WEATHERS = [self::RAIN, self::SNOW, self::PETALS, self::EMBERS];

    public static function timeKeys(): array
    {
        return array_keys(self::TIMES);
    }

    public static function weatherKeys(): array
    {
        return array_keys(self::WEATHERS);
    }
}
