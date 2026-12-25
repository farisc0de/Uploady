<?php

namespace Uploady;

/**
 * Create all shades of the design from one color
 *
 * Admins can select any color, also one that is hard to read on white. So every shade
 * is changed until it has enough contrast (WCAG AA: 4.5 for text and 3 for icons).
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class BrandColor
{
    /**
     * The color of the design. Its shades are in app.css
     */
    public const DEFAULT = '#0b6fae';

    private const TEXT = 4.6;
    private const ICON = 3.1;

    private const WHITE = [255, 255, 255];
    private const BLACK = [0, 0, 0];

    // The backgrounds in app.css
    private const LIGHT_CANVAS = [245, 247, 249];
    private const DARK_SURFACE = [30, 38, 47];

    /**
     * Check if a text is a color
     *
     * @param mixed $color
     *  The color, for example #0b6fae
     * @return bool
     */
    public static function isValid($color): bool
    {
        return is_string($color) && preg_match('/^#[0-9a-f]{6}$/iD', $color) === 1;
    }

    /**
     * Get the style element for a page
     *
     * @param string|null $color
     *  The color from the settings
     * @return string
     *  Return an empty text if the default color is used
     */
    public static function style($color): string
    {
        if (!self::isValid($color) || strtolower($color) === self::DEFAULT) {
            return '';
        }

        $css = '';

        foreach (self::shades($color) as $theme => $variables) {
            $css .= $theme === 'light' ? ':root,[data-bs-theme="light"]{' : '[data-bs-theme="dark"]{';

            foreach ($variables as $name => $value) {
                $css .= "--{$name}:{$value};";
            }

            $css .= '}';
        }

        return "<style>{$css}</style>\n";
    }

    /**
     * Create the variables of both themes
     *
     * @param string $color
     *  A valid color
     * @return array
     *  Return the variables of light and dark
     */
    public static function shades($color): array
    {
        $color = sscanf($color, '#%2x%2x%2x');

        return [
            'light' => self::theme($color, self::LIGHT_CANVAS, self::BLACK, 0.09),
            'dark' => self::theme($color, self::DARK_SURFACE, self::WHITE, 0.2),
        ];
    }

    /**
     * Create the variables of a theme
     *
     * @param array $color
     *  The color
     * @param array $background
     *  The color of the page
     * @param array $direction
     *  Black or white. Colors without enough contrast get closer to it
     * @param float $softness
     *  How much of the color is in the background of selected items
     * @return array
     */
    private static function theme(array $color, array $background, array $direction, float $softness): array
    {
        $fill = self::adjust($color, $background, $direction, self::ICON);
        // Black or white always has enough contrast
        $text = self::contrast($fill, self::WHITE) >= self::TEXT ? self::WHITE : self::BLACK;
        $away = $text === self::WHITE ? self::BLACK : self::WHITE;

        $soft = self::mix($background, $color, $softness);
        // Links are also on the background of selected items
        $link = self::adjust(self::adjust($color, $background, $direction, self::TEXT), $soft, $direction, self::TEXT);

        // The dark areas of the website have white text
        $night_end = self::adjust(self::mix($color, self::BLACK, 0.35), self::WHITE, self::BLACK, 8);
        $night_end = $direction === self::WHITE ? self::mix($night_end, self::BLACK, 0.3) : $night_end;

        return [
            'brand' => self::hex($fill),
            'brand-rgb' => implode(', ', $fill),
            'brand-hover' => self::hex(self::mix($fill, $away, 0.15)),
            'brand-active' => self::hex(self::mix($fill, $away, 0.28)),
            'brand-text' => self::hex($text),
            'brand-soft' => self::hex($soft),
            'bs-link-color' => self::hex($link),
            'bs-link-color-rgb' => implode(', ', $link),
            'bs-link-hover-color' => self::hex(self::mix($link, $direction, 0.2)),
            'bs-link-hover-color-rgb' => implode(', ', self::mix($link, $direction, 0.2)),
            'night' => self::hex(self::mix($night_end, self::BLACK, 0.45)),
            'night-end' => self::hex($night_end),
            'night-muted' => self::hex(self::adjust(self::mix($night_end, self::WHITE, 0.7), $night_end, self::WHITE, self::TEXT)),
            'night-accent' => self::hex(self::adjust(self::mix($color, self::WHITE, 0.3), $night_end, self::WHITE, self::TEXT)),
        ];
    }

    /**
     * Change a color until it has enough contrast
     *
     * @param array $color
     *  The color
     * @param array $background
     *  The color behind it
     * @param array $direction
     *  Black or white
     * @param float $contrast
     *  The contrast that is needed
     * @return array
     */
    private static function adjust(array $color, array $background, array $direction, float $contrast): array
    {
        for ($part = 0; $part < 1; $part += 0.02) {
            $shade = self::mix($color, $direction, $part);

            if (self::contrast($shade, $background) >= $contrast) {
                return $shade;
            }
        }

        return $direction;
    }

    /**
     * Get the contrast of two colors (WCAG 2)
     *
     * @param array $first
     *  A color
     * @param array $second
     *  Another color
     * @return float
     *  Return a number from 1 to 21
     */
    public static function contrast(array $first, array $second): float
    {
        $values = array_map(function ($color) {
            [$red, $green, $blue] = array_map(
                fn($part) => $part / 255 <= 0.04045 ? $part / 255 / 12.92 : (($part / 255 + 0.055) / 1.055) ** 2.4,
                $color
            );

            return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue + 0.05;
        }, [$first, $second]);

        return max($values) / min($values);
    }

    /**
     * Mix two colors
     *
     * @param array $color
     *  A color
     * @param array $other
     *  Another color
     * @param float $part
     *  How much of the other color is used, from 0 to 1
     * @return array
     */
    private static function mix(array $color, array $other, float $part): array
    {
        return array_map(fn($a, $b) => (int) round($a + ($b - $a) * $part), $color, $other);
    }

    /**
     * Convert a color to a text
     *
     * @param array $color
     *  The color
     * @return string
     */
    private static function hex(array $color): string
    {
        return sprintf('#%02x%02x%02x', ...$color);
    }
}
