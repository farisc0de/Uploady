<?php

namespace Uploady;

/**
 * Create the fields of a form with their labels
 *
 * All values are escaped, so they can be used as they are in the database.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Form
{
    /**
     * If this page has a field for a password
     *
     * @var bool
     */
    private static $has_password = false;

    /**
     * Check if a field for a password was created on this page
     *
     * @return bool
     */
    public static function hasPassword(): bool
    {
        return self::$has_password;
    }

    /**
     * Create an input
     *
     * @param string $name
     *  The name of the field. It is also used as the id
     * @param string $label
     *  The label
     * @param mixed $value
     *  The value
     * @param array $attributes
     *  More attributes, for example ['type' => 'email', 'required' => true]
     * @param string $help
     *  An explanation below the field
     * @return string
     *  Return the HTML code
     */
    public static function input($name, $label, $value = '', array $attributes = [], $help = ''): string
    {
        return self::field($name, $label, $help, sprintf(
            '<input value="%s"%s>',
            self::escape($value),
            self::attributes($name, $attributes + ['type' => 'text', 'class' => 'form-control'], $help)
        ));
    }

    /**
     * Create an input for a password with a button that shows it
     *
     * @param string $name
     *  The name of the field. It is also used as the id
     * @param string $label
     *  The label
     * @param array $texts
     *  The texts of the button: [show, hide]
     * @param array $attributes
     *  More attributes
     * @param string $aside
     *  HTML code next to the label, for example a link
     * @param string $help
     *  An explanation below the field
     * @return string
     *  Return the HTML code
     */
    public static function password($name, $label, array $texts, array $attributes = [], $aside = '', $help = ''): string
    {
        self::$has_password = true;

        return sprintf(
            '<div class="field">
                <div class="field-head"><label class="form-label" for="%1$s">%2$s</label>%3$s</div>
                <div class="password">
                    <input%4$s>
                    <button class="btn btn-icon" type="button" aria-controls="%1$s" data-show-password="%5$s" data-hide-password="%6$s">
                        <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">%5$s</span>
                    </button>
                </div>%7$s
            </div>',
            self::id($name),
            $label,
            $aside,
            self::attributes($name, $attributes + ['type' => 'password', 'class' => 'form-control'], $help),
            self::escape($texts[0]),
            self::escape($texts[1]),
            self::help($name, $help)
        );
    }

    /**
     * Create a text area
     *
     * @param string $name
     *  The name of the field. It is also used as the id
     * @param string $label
     *  The label
     * @param mixed $value
     *  The value
     * @param array $attributes
     *  More attributes
     * @param string $help
     *  An explanation below the field
     * @return string
     *  Return the HTML code
     */
    public static function textarea($name, $label, $value = '', array $attributes = [], $help = ''): string
    {
        return self::field($name, $label, $help, sprintf(
            '<textarea class="form-control"%s>%s</textarea>',
            self::attributes($name, $attributes + ['rows' => 3], $help),
            self::escape($value)
        ));
    }

    /**
     * Create a list of options
     *
     * @param string $name
     *  The name of the field. It is also used as the id
     * @param string $label
     *  The label
     * @param array $options
     *  The texts of the options with their values as keys
     * @param mixed $selected
     *  The value of the selected option
     * @param array $attributes
     *  More attributes
     * @param string $help
     *  An explanation below the field
     * @return string
     *  Return the HTML code
     */
    public static function select($name, $label, array $options, $selected = null, array $attributes = [], $help = ''): string
    {
        $html = '';

        foreach ($options as $value => $text) {
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                self::escape($value),
                (string) $value === (string) $selected ? ' selected' : '',
                self::escape($text)
            );
        }

        return self::field($name, $label, $help, sprintf(
            '<select class="form-select"%s>%s</select>',
            self::attributes($name, $attributes, $help),
            $html
        ));
    }

    /**
     * Create a switch that sends 1 or 0
     *
     * @param string $name
     *  The name of the field. It is also used as the id
     * @param string $label
     *  The label
     * @param mixed $is_on
     *  The state
     * @param string $help
     *  An explanation below the label
     * @return string
     *  Return the HTML code
     */
    public static function switch($name, $label, $is_on = false, $help = ''): string
    {
        return sprintf(
            '<div class="form-check form-switch field-switch">
                <input type="hidden" name="%1$s" value="0">
                <input class="form-check-input" type="checkbox" role="switch" value="1"%2$s%3$s>
                <label class="form-check-label" for="%1$s">%4$s</label>%5$s
            </div>',
            $name,
            self::attributes($name, [], $help),
            $is_on == true ? ' checked' : '',
            $label,
            self::help($name, $help)
        );
    }

    /**
     * Put a field together with its label
     */
    private static function field($name, $label, $help, $input): string
    {
        return sprintf(
            '<div class="field"><label class="form-label" for="%s">%s</label>%s%s</div>',
            self::id($name),
            $label,
            $input,
            self::help($name, $help)
        );
    }

    /**
     * Create the explanation of a field
     */
    private static function help($name, $help): string
    {
        return $help === '' ? '' : sprintf('<div class="form-text" id="%s-help">%s</div>', self::id($name), $help);
    }

    /**
     * Create the attributes of a field
     */
    private static function attributes($name, array $attributes, $help): string
    {
        $html = '';
        $attributes = ['id' => self::id($name), 'name' => $name]
            + ($help === '' ? [] : ['aria-describedby' => self::id($name) . '-help'])
            + $attributes;

        foreach ($attributes as $key => $value) {
            if ($value !== false && $value !== null) {
                $html .= $value === true ? " {$key}" : sprintf(' %s="%s"', $key, self::escape($value));
            }
        }

        return $html;
    }

    /**
     * Get the id of a field, because names can have brackets
     */
    private static function id($name): string
    {
        return trim(preg_replace('/[^\w-]+/', '_', $name), '_');
    }

    /**
     * Escape a value. Some values are already escaped in the database
     */
    private static function escape($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);
    }
}
