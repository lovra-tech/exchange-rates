<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Data;

/**
 * Curated ISO 4217 currency metadata.
 *
 * - decimals: official minor units. Currencies not listed in DECIMAL_EXCEPTIONS
 *   use the standard 2 decimals (the vast majority of ISO 4217).
 * - NAMES / SYMBOLS: display defaults for the most traded currencies, with
 *   Arabic names since most Lovra products serve Arabic-speaking merchants.
 *   Everything is editable in the database - these are only seeding defaults.
 */
final class IsoCurrencies
{
    /**
     * ISO 4217 currencies whose minor unit is not 2.
     * 0 = no decimals (JPY), 3 = thousandths (KWD), 4 = ten-thousandths (CLF).
     */
    public const DECIMAL_EXCEPTIONS = [
        // Zero-decimal currencies
        'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0,
        'JPY' => 0, 'KMF' => 0, 'KRW' => 0, 'PYG' => 0, 'RWF' => 0,
        'UGX' => 0, 'VND' => 0, 'VUV' => 0, 'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
        // Three-decimal currencies
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
        // Four-decimal currencies
        'CLF' => 4, 'UYW' => 4,
    ];

    /** English display names for major currencies. */
    public const NAMES = [
        'USD' => 'US Dollar', 'EUR' => 'Euro', 'GBP' => 'British Pound',
        'EGP' => 'Egyptian Pound', 'SAR' => 'Saudi Riyal', 'AED' => 'UAE Dirham',
        'KWD' => 'Kuwaiti Dinar', 'QAR' => 'Qatari Riyal', 'BHD' => 'Bahraini Dinar',
        'OMR' => 'Omani Rial', 'JOD' => 'Jordanian Dinar', 'IQD' => 'Iraqi Dinar',
        'LBP' => 'Lebanese Pound', 'SYP' => 'Syrian Pound', 'YER' => 'Yemeni Rial',
        'LYD' => 'Libyan Dinar', 'TND' => 'Tunisian Dinar', 'DZD' => 'Algerian Dinar',
        'MAD' => 'Moroccan Dirham', 'SDG' => 'Sudanese Pound', 'TRY' => 'Turkish Lira',
        'JPY' => 'Japanese Yen', 'CNY' => 'Chinese Yuan', 'CHF' => 'Swiss Franc',
        'CAD' => 'Canadian Dollar', 'AUD' => 'Australian Dollar', 'INR' => 'Indian Rupee',
        'RUB' => 'Russian Ruble', 'PKR' => 'Pakistani Rupee', 'BDT' => 'Bangladeshi Taka',
    ];

    /** Arabic display names for major currencies. */
    public const NAMES_AR = [
        'USD' => 'دولار أمريكي', 'EUR' => 'يورو', 'GBP' => 'جنيه إسترليني',
        'EGP' => 'جنيه مصري', 'SAR' => 'ريال سعودي', 'AED' => 'درهم إماراتي',
        'KWD' => 'دينار كويتي', 'QAR' => 'ريال قطري', 'BHD' => 'دينار بحريني',
        'OMR' => 'ريال عماني', 'JOD' => 'دينار أردني', 'IQD' => 'دينار عراقي',
        'LBP' => 'ليرة لبنانية', 'SYP' => 'ليرة سورية', 'YER' => 'ريال يمني',
        'LYD' => 'دينار ليبي', 'TND' => 'دينار تونسي', 'DZD' => 'دينار جزائري',
        'MAD' => 'درهم مغربي', 'SDG' => 'جنيه سوداني', 'TRY' => 'ليرة تركية',
        'JPY' => 'ين ياباني', 'CNY' => 'يوان صيني', 'CHF' => 'فرنك سويسري',
        'CAD' => 'دولار كندي', 'AUD' => 'دولار أسترالي', 'INR' => 'روبية هندية',
        'RUB' => 'روبل روسي', 'PKR' => 'روبية باكستانية', 'BDT' => 'تاكا بنغلاديشية',
    ];

    /** Common display symbols. */
    public const SYMBOLS = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'EGP' => 'ج.م',
        'SAR' => 'ر.س', 'AED' => 'د.إ', 'KWD' => 'د.ك', 'QAR' => 'ر.ق',
        'BHD' => 'د.ب', 'OMR' => 'ر.ع', 'JOD' => 'د.أ', 'IQD' => 'د.ع',
        'LBP' => 'ل.ل', 'SYP' => 'ل.س', 'YER' => 'ر.ي', 'LYD' => 'د.ل',
        'TND' => 'د.ت', 'DZD' => 'د.ج', 'MAD' => 'د.م', 'SDG' => 'ج.س',
        'TRY' => '₺', 'JPY' => '¥', 'CNY' => '¥', 'CHF' => 'CHF',
        'CAD' => 'C$', 'AUD' => 'A$', 'INR' => '₹', 'RUB' => '₽',
    ];

    public static function decimals(string $code): int
    {
        return self::DECIMAL_EXCEPTIONS[strtoupper($code)] ?? 2;
    }

    public static function name(string $code, string $locale = 'en'): ?string
    {
        $code = strtoupper($code);
        $map = str_starts_with($locale, 'ar') ? self::NAMES_AR : self::NAMES;

        return $map[$code] ?? self::NAMES[$code] ?? null;
    }

    public static function symbol(string $code): ?string
    {
        return self::SYMBOLS[strtoupper($code)] ?? null;
    }
}
