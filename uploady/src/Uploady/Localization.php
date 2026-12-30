<?php

namespace Uploady;

use PDOException;

/**
 * Simple Class that handles localization
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@protonmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Localization
{
    /**
     * The database connection
     *
     * @var Database
     */

    private $db;

    private string $languagesDir;

    /**
     * The constructor
     *
     * @param Database $db
     *  The database connection
     */
    public function __construct($db)
    {
        $this->db = $db;
        $this->languagesDir = realpath(APP_PATH . '/languages');
    }

    /**
     * Validate and sanitize language code to prevent path traversal
     *
     * @param string $language The language code
     * @return string|null Sanitized language code or null if invalid
     */
    private function validateLanguageCode(string $language): ?string
    {
        $sanitized = preg_replace('/[^a-zA-Z0-9_-]/', '', $language);

        if (empty($sanitized) || strlen($sanitized) > 10) {
            return null;
        }

        return $sanitized;
    }

    /**
     * Get safe path to language file with path traversal protection
     *
     * @param string $language The language code
     * @return string|null Safe file path or null if invalid
     */
    private function getLanguageFilePath(string $language): ?string
    {
        $sanitized = $this->validateLanguageCode($language);
        if ($sanitized === null) {
            return null;
        }

        $filePath = $this->languagesDir . '/' . $sanitized . '.json';
        $realPath = realpath($filePath);

        if ($realPath === false) {
            return $this->languagesDir . '/' . $sanitized . '.json';
        }

        if (!str_starts_with($realPath, $this->languagesDir)) {
            return null;
        }

        return $realPath;
    }

    /**
     * Read a language file that belongs to Uploady
     *
     * @param string $language
     *  The language code
     * @return array|null
     *  Return the texts or null if there is no file
     */
    private function readFile(string $language): ?array
    {
        $path = $this->getLanguageFilePath($language);
        $texts = $path && is_file($path) ? json_decode(file_get_contents($path), true) : null;

        return is_array($texts) ? $texts : null;
    }

    /**
     * Read the texts that an admin changed
     *
     * @param string $language
     *  The language code
     * @return array|null
     *  Return the texts or null if there is no file
     */
    private function readChanges(string $language): ?array
    {
        $path = CustomFiles::path("languages/{$this->validateLanguageCode($language)}.json");
        $texts = is_file($path) ? json_decode(file_get_contents($path), true) : null;

        return is_array($texts) ? $texts : null;
    }

    /**
     * Get the texts without the changes to this language
     *
     * The English text is used if a translation is missing.
     *
     * @param string $language
     *  The language code
     * @return array
     *  Return the texts
     */
    private function defaultTexts(string $language): array
    {
        $texts = $this->readFile($language) ?? [];

        return $language === 'en' ? $texts : array_replace_recursive($this->loadLangauge('en') ?? [], $texts);
    }

    /**
     * Function to load language file in array
     *
     * @param string $language
     *  The language file name
     * @return array|null
     *  An array contains the language file data
     */
    public function loadLangauge(string $language): ?array
    {
        $default = $this->readFile($language);
        $changes = $this->readChanges($language);

        if ($default === null && $changes === null) {
            return null;
        }

        return array_replace_recursive($this->defaultTexts($language), $changes ?? []);
    }

    /**
     * Function to create a new language file
     *
     * @param string $language
     *  The language file name
     * @return bool
     *  Create a new language file
     */
    public function createLanguage(string $language): bool
    {
        $sanitized = $this->validateLanguageCode($language);

        // It has no texts yet, so the English ones are shown
        return $sanitized !== null && CustomFiles::save("languages/{$sanitized}.json", '{}');
    }

    /**
     * Functopm to update language direction
     * @param mixed $language
     *  The language code
     * @param mixed $direction
     *  The language direction
     * @return bool
     *  True if the language direction updated successfully, false otherwise
     * @throws PDOException
     *  If the query failed to execute
     */
    public function updateLanguageDirection($language, $direction)
    {
        $query = "UPDATE languages SET language_direction = :direction WHERE language_code = :code";

        $this->db->prepare($query);

        $this->db->bind(":direction", $direction, \PDO::PARAM_STR);

        $this->db->bind(":code", $language, \PDO::PARAM_STR);

        return $this->db->execute();
    }

    /**
     * Function to update language file
     *
     * @param string $type
     *  The group of the texts, for example general
     * @param array $data
     *  An array contains the new data
     * @param string $language
     *  The language file name
     * @return bool
     *  Update the language file
     */
    public function updateLanguage(string $type, array $data, string $language): bool
    {
        $sanitized = $this->validateLanguageCode($language);

        if ($sanitized === null || !$this->loadLangauge($language)) {
            return false;
        }

        $type = preg_replace('/[^a-zA-Z0-9_]/', '', $type);
        $default = $this->defaultTexts($language);
        $changes = $this->readChanges($language) ?? [];

        // Only store the changed texts, so an update can improve the other ones
        foreach ($data as $key => $value) {
            $safeKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key);

            if ($value === html_entity_decode($default[$type][$safeKey] ?? '', ENT_QUOTES, 'UTF-8')) {
                unset($changes[$type][$safeKey]);
            } else {
                $changes[$type][$safeKey] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            }
        }

        return CustomFiles::save(
            "languages/{$sanitized}.json",
            json_encode((object) array_filter($changes), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Function to delete language file
     *
     * @param string $language
     *  The language file name
     * @return bool
     *  Delete the language file
     */
    public function deleteLanguage(string $language): bool
    {
        if ($language === 'en') {
            return false;
        }

        $filePath = $this->getLanguageFilePath($language);

        if ($filePath === null || !file_exists($filePath)) {
            return false;
        }

        return unlink($filePath);
    }

    /**
     * Function to change the current language
     *
     * @return mixed
     *  The current language
     */
    public function setLanguage($language)
    {
        $_SESSION['language'] = $language;
    }

    /**
     * Function to get the current language
     *
     * @return mixed
     *  The current language
     */
    public function getLanguage()
    {
        if (isset($_SESSION['language'])) {
            return $_SESSION['language'];
        } else {
            return "en";
        }
    }

    /**
     * Function to get all active languages
     *
     * @return mixed
     *  An array contains all active languages
     */
    public function getActiveLanguages()
    {
        $languages = "SELECT * FROM languages WHERE is_active = 1";

        $this->db->prepare($languages);

        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Function to get all languages
     *
     * @return mixed
     *  An array contains all languages
     */
    public function getLanguages()
    {
        $languages = "SELECT * FROM languages";

        $this->db->prepare($languages);

        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Function to get language by code
     *
     * @param mixed $code
     *  The language code
     * @return mixed
     *  An array contains the language data
     */
    public function getLanguageByCode($code)
    {
        $language = "SELECT * FROM languages WHERE language_code = :code";

        $this->db->prepare($language);

        $this->db->bind(":code", $code);

        $this->db->execute();

        return $this->db->single();
    }

    /**
     * Function to add new language
     *
     * @param mixed $code
     *  The language code
     * @return mixed
     *  True if the language added successfully, false otherwise
     */
    public function activateLanguage($code)
    {
        if (!$this->loadLangauge($code) && !$this->createLanguage($code)) {
            return false;
        }

        $language = "UPDATE languages SET is_active = 1 WHERE language_code = :code";

        $this->db->prepare($language);

        $this->db->bind(":code", $code);

        return $this->db->execute();
    }

    /**
     * Function to deactivate language
     *
     * @param mixed $code
     *  The language code
     * @return mixed
     *  True if the language deactivated successfully, false otherwise
     */

    public function deactivateLanguage($code)
    {
        $language = "UPDATE languages SET is_active = 0 WHERE language_code = :code";

        $this->db->prepare($language);

        $this->db->bind(":code", $code);

        return $this->db->execute();
    }
}
