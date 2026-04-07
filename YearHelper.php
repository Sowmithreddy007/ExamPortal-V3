<?php
/**
 * Helper class for mapping Academic Years to Graduation Years
 */
class YearHelper
{

    // Formula: 1st Year = CurrentYear + 3
    // 2nd Year = CurrentYear + 2
    // 3rd Year = CurrentYear + 1
    // 4th Year = CurrentYear (Graduating year)

    public static function getGradYearFromLabel($label)
    {
        $parsedYear = self::parseYearValue($label);
        if ($parsedYear !== null) {
            return $parsedYear;
        }

        return intval(date('Y')); // Fallback
    }

    public static function getLabelFromGradYear($gradYear)
    {
        $currentYear = intval(date('Y'));
        $diff = intval($gradYear) - $currentYear;

        if ($diff == 3)
            return '1st Year';
        if ($diff == 2)
            return '2nd Year';
        if ($diff == 1)
            return '3rd Year';
        if ($diff == 0)
            return '4th Year';

        // If it's a past year, show Absolute year or Alumni
        if ($diff < 0)
            return "Alumni ($gradYear)";
        // If it's future beyond 1st year
        return "Future ($gradYear)";
    }

    public static function getYearDropdownOptions()
    {
        return [
            '1st Year' => '1st Year',
            '2nd Year' => '2nd Year',
            '3rd Year' => '3rd Year',
            '4th Year' => '4th Year'
        ];
    }

    public static function parseYearValue($value)
    {
        if ($value === null) {
            return null;
        }

        $rawValue = trim((string) $value);
        if ($rawValue === '') {
            return null;
        }

        $currentYear = intval(date('Y'));
        $normalized = strtolower($rawValue);
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $normalized);
        $normalized = trim((string) $normalized);

        $yearMap = [
            '1' => $currentYear + 3,
            '1st' => $currentYear + 3,
            '1 year' => $currentYear + 3,
            '1st year' => $currentYear + 3,
            'first year' => $currentYear + 3,
            '2' => $currentYear + 2,
            '2nd' => $currentYear + 2,
            '2 year' => $currentYear + 2,
            '2nd year' => $currentYear + 2,
            'second year' => $currentYear + 2,
            '3' => $currentYear + 1,
            '3rd' => $currentYear + 1,
            '3 year' => $currentYear + 1,
            '3rd year' => $currentYear + 1,
            'third year' => $currentYear + 1,
            '4' => $currentYear,
            '4th' => $currentYear,
            '4 year' => $currentYear,
            '4th year' => $currentYear,
            'fourth year' => $currentYear,
        ];

        if (isset($yearMap[$normalized])) {
            return $yearMap[$normalized];
        }

        if (preg_match('/^\d{4}$/', $rawValue)) {
            return intval($rawValue);
        }

        if (preg_match('/^[1-4]$/', $rawValue)) {
            return $yearMap[$rawValue];
        }

        return null;
    }
}
?>
