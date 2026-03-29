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
        $currentYear = intval(date('Y'));
        switch ($label) {
            case '1st Year':
                return $currentYear + 3;
            case '2nd Year':
                return $currentYear + 2;
            case '3rd Year':
                return $currentYear + 1;
            case '4th Year':
                return $currentYear;
            default:
                return $currentYear; // Fallback
        }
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
}
?>