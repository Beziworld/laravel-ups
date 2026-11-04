<?php

declare(strict_types=1);

namespace Beziworld\Ups\Enums;

/**
 * UPS service codes accepted by the Shipping and Rating APIs.
 *
 * Any other code from the UPS appendix can be passed as a plain string.
 */
enum Service: string
{
    case NextDayAir = '01';
    case SecondDayAir = '02';
    case Ground = '03';
    case WorldwideExpress = '07';
    case WorldwideExpedited = '08';
    case Standard = '11';
    case ThreeDaySelect = '12';
    case NextDayAirSaver = '13';
    case NextDayAirEarly = '14';
    case WorldwideEconomyDdu = '17';
    case WorldwideExpressPlus = '54';
    case SecondDayAirAm = '59';
    case WorldwideSaver = '65';
    case AccessPointEconomy = '70';
    case WorldwideExpressFreightMidday = '71';
    case WorldwideEconomyDdp = '72';
    case Express1200 = '74';
    case HeavyGoods = '75';
    case WorldwideExpressFreight = '96';

    public function label(): string
    {
        return match ($this) {
            self::NextDayAir => 'UPS Next Day Air',
            self::SecondDayAir => 'UPS 2nd Day Air',
            self::Ground => 'UPS Ground',
            self::WorldwideExpress => 'UPS Worldwide Express',
            self::WorldwideExpedited => 'UPS Worldwide Expedited',
            self::Standard => 'UPS Standard',
            self::ThreeDaySelect => 'UPS 3 Day Select',
            self::NextDayAirSaver => 'UPS Next Day Air Saver',
            self::NextDayAirEarly => 'UPS Next Day Air Early',
            self::WorldwideEconomyDdu => 'UPS Worldwide Economy DDU',
            self::WorldwideExpressPlus => 'UPS Worldwide Express Plus',
            self::SecondDayAirAm => 'UPS 2nd Day Air A.M.',
            self::WorldwideSaver => 'UPS Worldwide Saver',
            self::AccessPointEconomy => 'UPS Access Point Economy',
            self::WorldwideExpressFreightMidday => 'UPS Worldwide Express Freight Midday',
            self::WorldwideEconomyDdp => 'UPS Worldwide Economy DDP',
            self::Express1200 => 'UPS Express 12:00',
            self::HeavyGoods => 'UPS Heavy Goods',
            self::WorldwideExpressFreight => 'UPS Worldwide Express Freight',
        };
    }

    /**
     * Human-readable name of a service code, or null for codes outside this enum.
     */
    public static function labelFor(string $code): ?string
    {
        return self::tryFrom($code)?->label();
    }
}
