<?php

namespace Uploady\Handler;

/**
 * Class to Handle adding files to the database
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class UploadHandler
{
    /**
     * The file extensions of the types in the admin panel
     */
    private const TYPES = [
        'image' => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'bmp', 'tif', 'tiff', 'ico', 'psd', 'tga', 'avif', 'heic', 'heif'],
        'video' => ['mp4', 'm4v', 'mov', 'avi', 'mkv', 'webm', 'wmv', 'flv', 'mpg', 'mpeg', '3gp', '3g2', 'ogm', 'rm', 'ram'],
        'audio' => ['mp3', 'wav', 'ogg', 'flac', 'm4a', 'aac', 'wma', 'oga', '3ga', 'ra'],
        'document' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'rtf', 'csv', 'md', 'markdown', 'epub', 'mobi', 'pps', 'xml', 'json'],
        'archive' => ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'gtar', 'ace', 'iso'],
    ];

    /**
     * The name of an upload. Old rows can have data that is not valid
     */
    private const FILENAME = "CONVERT(IF(JSON_VALID(files.file_data), JSON_UNQUOTE(JSON_EXTRACT(files.file_data, '$.filename')), '') USING utf8mb4) COLLATE utf8mb4_unicode_ci";

    /**
     * The country of a file, if the database could not be upgraded
     */
    private const COUNTRY = "IF(JSON_VALID(user_data), JSON_UNQUOTE(JSON_EXTRACT(user_data, '$.country')), '')";

    /**
     * If the database has the columns that make lists fast. Null if this is not known yet
     *
     * @var bool|null
     */
    private $has_list_columns = null;

    /**
     * The names of the indexes for lists. Null if they are not known yet
     *
     * @var array|null
     */
    private $list_indexes = null;

    /**
     * Database Object
     *
     * @var \Uploady\Database
     */
    private $db;

    /**
     * UploadHandler class constructor
     **/
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Add a file to the database
     *
     * @param string $file_id
     *  The file id
     * @param string $user_id
     *  The user id
     * @param string $file_data
     *  The file data
     * @param string $user_data
     *  The user data
     * @return bool
     *  True if the file was added successfully
     */
    public function addFile($file_id, $user_id, $file_data, $user_data, $file_settings)
    {
        $this->db->prepare(
            "INSERT INTO files (
                file_id,user_id,file_data,user_data,file_settings,uploaded_at) 
                VALUES
                (:file_id,:user_id,:file_data,:user_data,:file_settings,:uploaded_at)"
        );

        $data = json_decode($file_data);

        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->bind(":file_data", $file_data, \PDO::PARAM_STR);
        $this->db->bind(":user_data", $user_data, \PDO::PARAM_STR);
        $this->db->bind(":file_settings", $file_settings, \PDO::PARAM_STR);
        $this->db->bind(":uploaded_at", $data->uploaddate, \PDO::PARAM_STR);

        return $this->db->execute();
    }

    /**
     * Check if a file exists in the database
     *
     * @param string $file_id
     *  The file id
     * @return bool
     *  True if the file exists
     */
    public function fileExist($file_id)
    {
        $this->db->prepare("SELECT * FROM files WHERE file_id = :id");

        $this->db->bind(":id", $file_id, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            return ($this->db->rowCount()) ? true : false;
        }

        return false;
    }

    /**
     * Check if a user exists in the database
     *
     * @param string $user_id
     *  The user id
     * @return bool
     *  True if the user exists
     */
    public function userExist($user_id)
    {
        $this->db->prepare("SELECT * FROM files WHERE user_id = :id");

        $this->db->bind(":id", $user_id, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            if ($this->db->execute()) {
                return ($this->db->rowCount()) ? true : false;
            }
        }

        return false;
    }

    /**
     * Get a file from the database
     *
     * @param string $file_id
     *  The file id
     * @return object
     *  The file data
     */
    public function getFile($file_id)
    {
        $this->db->prepare("SELECT * FROM files WHERE file_id = :id");

        $this->db->bind(":id", $file_id, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            return $this->db->single();
        }

        return [];
    }

    /**
     * Update a file in the database
     *
     * @param string $file_id
     *  The file id
     * @param string $user_id
     *  The user id
     * @param string $file_data
     *  The file data
     * @return bool
     *  True if the file was updated successfully
     */
    public function updateFile($file_id, $user_id, $file_data)
    {
        $this->db->prepare(
            "UPDATE files SET user_id = :user_id, file_data = :file_data WHERE file_id = :file_id"
        );

        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->bind(":file_data", $file_data, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            return true;
        }

        return false;
    }

    /**
     * Update a file settings in the database
     *
     * @param string $file_id
     *  The file id
     * @param string $user_id
     *  The file data
     * @param string $file_settings
     *  The file settings
     * @return bool
     *  True if the file was updated successfully
     */
    public function updateFileSettings($file_id, $user_id, $file_settings)
    {
        $this->db->prepare(
            "UPDATE files SET file_settings = :file_settings WHERE file_id = :file_id AND user_id = :user_id"
        );

        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->bind(":file_settings", $file_settings, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            return true;
        }

        return false;
    }

    /**
     * Delete a file from the database
     *
     * @param string $file_id
     *  The file id
     * @param string $user_id
     *  The user id
     * @return bool
     *  True if the file was deleted successfully
     */
    public function deleteFile($file_id, $user_id)
    {
        $this->db->prepare("DELETE FROM files WHERE file_id = :id AND user_id = :uid");

        $this->db->bind(":id", $file_id, \PDO::PARAM_STR);
        $this->db->bind(":uid", $user_id, \PDO::PARAM_STR);
        $this->db->execute();

        // The file can belong to someone else
        if ($this->db->rowCount() === 0) {
            return false;
        }

        (new \Uploady\Comments($this->db))->deleteByFile($file_id);

        return true;
    }

    /**
     * Delete a file from the database as admin
     *
     * @param string $file_id
     *  The file id
     * @return bool
     *  True if the file was deleted successfully
     */
    public function deleteFileAsAdmin($file_id)
    {
        (new \Uploady\Comments($this->db))->deleteByFile($file_id);

        $this->db->prepare("DELETE FROM files WHERE file_id = :id");

        $this->db->bind(":id", $file_id, \PDO::PARAM_STR);

        return $this->db->execute();
    }

    /**
     * Delete all the files of a user from the database and the disk
     *
     * @param object $account
     *  The user row
     * @param \Uploady\User $user
     *  An object from the User class
     * @param \Uploady\Utils $utils
     *  An object from the Utils class
     * @return void
     */
    public function deleteUserFiles($account, $user, $utils)
    {
        // Some old accounts share a user id, so the files can belong to someone else too
        if ($user->countByUserId($account->user_id) !== 1) {
            return;
        }

        foreach ($this->getFilesById($account->user_id) as $file) {
            $this->deleteFile($file->file_id, $account->user_id);
            $utils->deleteUploadedFile($account->user_id, json_decode($file->file_data));
        }
    }

    /**
     * Get all files from the database
     *
     * @return array
     *  The files data
     */
    public function getFiles()
    {
        $this->db->prepare('SELECT * FROM files');

        if ($this->db->execute()) {
            return $this->db->resultset();
        }

        return [];
    }

    /**
     * Get all files from the database by user id
     *
     * @param string $user_id
     *  The user id
     * @return array
     *  The files data
     */
    public function getFilesById($user_id)
    {
        $this->db->prepare('SELECT * FROM files WHERE user_id = :uid');

        $this->db->bind(':uid', $user_id, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            return $this->db->resultset();
        }

        return [];
    }

    /**
     * Get all files from the database by user id
     *
     * @param string $user_id
     *  The user id
     * @return array
     *  The files data
     */
    public function addDownload($file_id)
    {
        $this->db->prepare("UPDATE files SET downloads = COALESCE(downloads, 0) + 1 WHERE file_id = :file_id LIMIT 1;");

        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);

        return $this->db->execute();
    }

    /**
     * Get the number of downloads from the database
     *
     * @return int
     *  The number of downloads
     * @throws \PDOException
     *  If the prepare fails
     */
    public function getDownloadsTotal()
    {
        $this->db->prepare("SELECT SUM(downloads) AS total FROM files");
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Get the latest files from the database
     *
     * @return array
     *  The files data
     * @throws \PDOException
     *  If the prepare fails
     */
    public function getLatestFiles()
    {
        $this->db->prepare("SELECT * FROM files ORDER BY uploaded_at DESC LIMIT 10");

        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Function to know how many files
     *
     * @return int
     *  Return the number of files
     */
    public function countFiles()
    {
        $this->db->prepare("SELECT COUNT(*) AS total FROM files");
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Returns an array with the pre-defined countries names and codes
     *
     * @return array
     *  Return an array that contains the pre-defined countries
     */
    public function getCountries()
    {
        return [
            "AF" => "Afghanistan",
            "AX" => "Aland Islands",
            "AL" => "Albania",
            "DZ" => "Algeria",
            "AS" => "American Samoa",
            "AD" => "Andorra",
            "AO" => "Angola",
            "AI" => "Anguilla",
            "AQ" => "Antarctica",
            "AG" => "Antigua And Barbuda",
            "AR" => "Argentina",
            "AM" => "Armenia",
            "AW" => "Aruba",
            "AU" => "Australia",
            "AT" => "Austria",
            "AZ" => "Azerbaijan",
            "BS" => "Bahamas",
            "BH" => "Bahrain",
            "BD" => "Bangladesh",
            "BB" => "Barbados",
            "BY" => "Belarus",
            "BE" => "Belgium",
            "BZ" => "Belize",
            "BJ" => "Benin",
            "BM" => "Bermuda",
            "BT" => "Bhutan",
            "BO" => "Bolivia",
            "BA" => "Bosnia And Herzegovina",
            "BW" => "Botswana",
            "BV" => "Bouvet Island",
            "BR" => "Brazil",
            "IO" => "British Indian Ocean Territory",
            "BN" => "Brunei Darussalam",
            "BG" => "Bulgaria",
            "BF" => "Burkina Faso",
            "BI" => "Burundi",
            "KH" => "Cambodia",
            "CM" => "Cameroon",
            "CA" => "Canada",
            "CV" => "Cape Verde",
            "KY" => "Cayman Islands",
            "CF" => "Central African Republic",
            "TD" => "Chad",
            "CL" => "Chile",
            "CN" => "China",
            "CX" => "Christmas Island",
            "CC" => "Cocos (Keeling) Islands",
            "CO" => "Colombia",
            "KM" => "Comoros",
            "CG" => "Congo",
            "CD" => "Democratic Republic of Congo",
            "CK" => "Cook Islands",
            "CR" => "Costa Rica",
            "CI" => "Cote D\"Ivoire",
            "HR" => "Croatia",
            "CU" => "Cuba",
            "CY" => "Cyprus",
            "CZ" => "Czech Republic",
            "DK" => "Denmark",
            "DJ" => "Djibouti",
            "DM" => "Dominica",
            "DO" => "Dominican Republic",
            "EC" => "Ecuador",
            "EG" => "Egypt",
            "SV" => "El Salvador",
            "GQ" => "Equatorial Guinea",
            "ER" => "Eritrea",
            "EE" => "Estonia",
            "ET" => "Ethiopia",
            "FK" => "Falkland Islands (Malvinas)",
            "FO" => "Faroe Islands",
            "FJ" => "Fiji",
            "FI" => "Finland",
            "FR" => "France",
            "GF" => "French Guiana",
            "PF" => "French Polynesia",
            "TF" => "French Southern Territories",
            "GA" => "Gabon",
            "GM" => "Gambia",
            "GE" => "Georgia",
            "DE" => "Germany",
            "GH" => "Ghana",
            "GI" => "Gibraltar",
            "GR" => "Greece",
            "GL" => "Greenland",
            "GD" => "Grenada",
            "GP" => "Guadeloupe",
            "GU" => "Guam",
            "GT" => "Guatemala",
            "GG" => "Guernsey",
            "GN" => "Guinea",
            "GW" => "Guinea-Bissau",
            "GY" => "Guyana",
            "HT" => "Haiti",
            "HM" => "Heard Island & Mcdonald Islands",
            "VA" => "Holy See (Vatican City State)",
            "HN" => "Honduras",
            "HK" => "Hong Kong",
            "HU" => "Hungary",
            "IS" => "Iceland",
            "IN" => "India",
            "ID" => "Indonesia",
            "IR" => "Islamic Republic Of Iran",
            "IQ" => "Iraq",
            "IE" => "Ireland",
            "IM" => "Isle Of Man",
            "IL" => "Israel",
            "IT" => "Italy",
            "JM" => "Jamaica",
            "JP" => "Japan",
            "JE" => "Jersey",
            "JO" => "Jordan",
            "KZ" => "Kazakhstan",
            "KE" => "Kenya",
            "KI" => "Kiribati",
            "KR" => "Korea",
            "XK" => "Kosovo",
            "KW" => "Kuwait",
            "KG" => "Kyrgyzstan",
            "KP" => "North Korea",
            "LA" => "Lao People\"s Democratic Republic",
            "LV" => "Latvia",
            "LB" => "Lebanon",
            "LS" => "Lesotho",
            "LR" => "Liberia",
            "LY" => "Libyan Arab Jamahiriya",
            "LI" => "Liechtenstein",
            "LT" => "Lithuania",
            "LU" => "Luxembourg",
            "MO" => "Macao",
            "MK" => "Macedonia",
            "MG" => "Madagascar",
            "MW" => "Malawi",
            "MY" => "Malaysia",
            "MV" => "Maldives",
            "ML" => "Mali",
            "MT" => "Malta",
            "MH" => "Marshall Islands",
            "MQ" => "Martinique",
            "MR" => "Mauritania",
            "MU" => "Mauritius",
            "YT" => "Mayotte",
            "MX" => "Mexico",
            "FM" => "Federated States Of Micronesia",
            "MD" => "Moldova",
            "MC" => "Monaco",
            "MN" => "Mongolia",
            "ME" => "Montenegro",
            "MS" => "Montserrat",
            "MA" => "Morocco",
            "MZ" => "Mozambique",
            "MM" => "Myanmar",
            "NA" => "Namibia",
            "NR" => "Nauru",
            "NP" => "Nepal",
            "NL" => "Netherlands",
            "AN" => "Netherlands Antilles",
            "NC" => "New Caledonia",
            "NZ" => "New Zealand",
            "NI" => "Nicaragua",
            "NE" => "Niger",
            "NG" => "Nigeria",
            "NU" => "Niue",
            "NF" => "Norfolk Island",
            "MP" => "Northern Mariana Islands",
            "NO" => "Norway",
            "OM" => "Oman",
            "PK" => "Pakistan",
            "PW" => "Palau",
            "PS" => "Palestinian Territory, Occupied",
            "PA" => "Panama",
            "PG" => "Papua New Guinea",
            "PY" => "Paraguay",
            "PE" => "Peru",
            "PH" => "Philippines",
            "PN" => "Pitcairn",
            "PL" => "Poland",
            "PT" => "Portugal",
            "PR" => "Puerto Rico",
            "QA" => "Qatar",
            "RE" => "Reunion",
            "RO" => "Romania",
            "RU" => "Russian Federation",
            "RW" => "Rwanda",
            "BL" => "Saint Barthelemy",
            "SH" => "Saint Helena",
            "KN" => "Saint Kitts And Nevis",
            "LC" => "Saint Lucia",
            "MF" => "Saint Martin",
            "PM" => "Saint Pierre And Miquelon",
            "VC" => "Saint Vincent And Grenadines",
            "WS" => "Samoa",
            "SM" => "San Marino",
            "ST" => "Sao Tome And Principe",
            "SA" => "Saudi Arabia",
            "SN" => "Senegal",
            "RS" => "Serbia",
            "SC" => "Seychelles",
            "SL" => "Sierra Leone",
            "SG" => "Singapore",
            "SK" => "Slovakia",
            "SI" => "Slovenia",
            "SB" => "Solomon Islands",
            "SO" => "Somalia",
            "XS" => "Somaliland",
            "ZA" => "South Africa",
            "GS" => "South Georgia And Sandwich Isl.",
            "SS" => "South Sudan",
            "ES" => "Spain",
            "LK" => "Sri Lanka",
            "SD" => "Sudan",
            "SR" => "Suriname",
            "SJ" => "Svalbard And Jan Mayen",
            "SZ" => "Swaziland",
            "SE" => "Sweden",
            "CH" => "Switzerland",
            "SY" => "Syrian Arab Republic",
            "TW" => "Taiwan",
            "TJ" => "Tajikistan",
            "TZ" => "Tanzania",
            "TH" => "Thailand",
            "TL" => "Timor-Leste",
            "TG" => "Togo",
            "TK" => "Tokelau",
            "TO" => "Tonga",
            "TT" => "Trinidad And Tobago",
            "TN" => "Tunisia",
            "TR" => "Turkey",
            "TM" => "Turkmenistan",
            "TC" => "Turks And Caicos Islands",
            "TV" => "Tuvalu",
            "UG" => "Uganda",
            "UA" => "Ukraine",
            "AE" => "United Arab Emirates",
            "GB" => "United Kingdom",
            "US" => "United States",
            "UM" => "United States Outlying Islands",
            "UY" => "Uruguay",
            "UZ" => "Uzbekistan",
            "VU" => "Vanuatu",
            "VE" => "Venezuela",
            "VN" => "Viet Nam",
            "VG" => "Virgin Islands, British",
            "VI" => "Virgin Islands, U.S.",
            "WF" => "Wallis And Futuna",
            "EH" => "Western Sahara",
            "YE" => "Yemen",
            "ZM" => "Zambia",
            "ZW" => "Zimbabwe",
            "X" => "Unknown"
        ];
    }

    /**
     * Get one page of the files that match the filters
     *
     * @param array $filters
     *  search, type, user_id, sort and order
     * @param int $limit
     *  The number of files
     * @param int $offset
     *  The number of files to skip
     * @return array
     *  Return the rows with the id and the name of the owner
     */
    public function getFiltered(array $filters, int $limit, int $offset): array
    {
        $columns = [
            'name' => $this->listColumn('filename', self::FILENAME),
            'owner' => 'users.username',
            'downloads' => 'COALESCE(files.downloads, 0)',
            'uploaded' => 'files.uploaded_at',
        ];

        $direction = $filters['order'] === 'desc' ? 'DESC' : 'ASC';
        $column = $columns[$filters['sort']] ?? $columns['uploaded'];

        $order = "ORDER BY {$column} {$direction}, files.id {$direction}";
        $page = "LIMIT {$limit} OFFSET {$offset}";

        // Databases read the large rows to sort them, although everything is in the index.
        // The LIMIT of the inner query stops this, and the list is sorted afterwards
        [$start, $end] = $this->isWholeList($filters)
            ? ["SELECT files.id", "{$order} {$page}"]
            : [
                "SELECT list.id FROM (SELECT files.id, {$column} AS sort_value",
                "LIMIT 1000000000) AS list ORDER BY list.sort_value {$direction}, list.id {$direction} {$page}",
            ];

        // The rows have QR codes and are large, so they are only read for this page
        $this->runFiltered(
            "SELECT files.*, users.id AS owner_id, users.username AS owner FROM ({$start}",
            $filters,
            "{$end}) AS page JOIN files ON files.id = page.id LEFT JOIN users ON users.user_id = files.user_id {$order}"
        );

        return $this->db->resultset();
    }

    /**
     * Count the files that match the filters
     *
     * @param array $filters
     *  search, type, user_id and status
     * @return int
     *  Return the number of files
     */
    public function countFiltered(array $filters): int
    {
        $this->runFiltered("SELECT COUNT(*) AS total", $filters);

        return (int) $this->db->single()->total;
    }

    /**
     * Check if a list has all files in an order that the database can read directly
     *
     * This is not fast with a filter. If there are few results, the database would have to
     * read nearly all files to find them.
     *
     * @param array $filters
     *  The filters of the list
     * @return bool
     */
    private function isWholeList(array $filters): bool
    {
        return in_array($filters['sort'], ['uploaded', 'owner'], true)
            && $filters['search'] . $filters['type'] . $filters['user_id'] . ($filters['status'] ?? '') . ($filters['tag'] ?? '')
                . ($filters['country'] ?? '') . ($filters['from'] ?? '') . ($filters['to'] ?? '') === '';
    }

    /**
     * Get the name of a column that makes lists fast
     *
     * @param string $column
     *  The name of the column
     * @param string $fallback
     *  The SQL code that is used if the database could not be upgraded
     * @return string
     */
    private function listColumn($column, $fallback): string
    {
        if ($this->has_list_columns === null) {
            // The upgrade adds this one after the others
            $this->db->query("SHOW COLUMNS FROM files LIKE 'country'");
            $this->has_list_columns = $this->db->resultset() !== [];
        }

        return $this->has_list_columns ? "files.{$column}" : "({$fallback})";
    }

    /**
     * Check if an index for lists exists
     *
     * @param string $name
     *  The name of the index
     * @return bool
     */
    private function hasIndex($name): bool
    {
        if ($this->list_indexes === null) {
            $this->db->query("SHOW INDEX FROM files WHERE Key_name IN ('file_list', 'file_tags')");
            $this->list_indexes = array_column($this->db->resultset(), 'Key_name');
        }

        return in_array($name, $this->list_indexes, true);
    }

    /**
     * Get the conditions for the days and the country of a list
     *
     * @param array $filters
     *  from, to and country
     * @return array
     *  Return the SQL conditions and their values
     */
    private function getRangeConditions(array $filters): array
    {
        $filters = array_filter($filters);
        $conditions = array_intersect_key([
            'country' => $this->listColumn('country', self::COUNTRY) . ' = :country',
            'from' => 'files.uploaded_at >= :from',
            'to' => 'files.uploaded_at < :to',
        ], $filters);
        $values = [];

        foreach (array_keys($conditions) as $name) {
            $values[":{$name}"] = $filters[$name];
        }

        if (isset($values[':to'])) {
            // With all files of the last day
            $values[':to'] = date('Y-m-d', strtotime("{$values[':to']} +1 day"));
        }

        return [$conditions, $values];
    }

    /**
     * Run a query for the files that match the filters
     *
     * @param string $select
     *  The start of the query
     * @param array $filters
     *  search, type, user_id and status
     * @param string $end
     *  The end of the query
     * @return void
     */
    private function runFiltered(string $select, array $filters, string $end = ''): void
    {
        [$conditions, $values] = $this->getRangeConditions($filters);
        $conditions[] = '1 = 1';
        $name = $this->listColumn('filename', self::FILENAME);

        // The database selects the index for days and countries, it depends on their files
        $index = $values || $this->isWholeList($filters) ? '' : 'file_list';

        if ($filters['search'] !== '') {
            $conditions['search'] = "{$name} LIKE :search";

            // Reports have the id of a file. This condition is slow, so it is only used for ids
            if (preg_match('/^[0-9a-f]{64}$/D', $filters['search'])) {
                $conditions['search'] = "({$name} LIKE :search OR files.file_id = :id)";
                $values[':id'] = $filters['search'];
            }

            $values[':search'] = '%' . addcslashes($filters['search'], '%_\\') . '%';
        }

        if (isset(self::TYPES[$filters['type']])) {
            $conditions[] = "{$name} REGEXP :type";
            $values[':type'] = '[.](' . implode('|', self::TYPES[$filters['type']]) . ')$';
        }

        if (($filters['status'] ?? '') === 'blocked') {
            $conditions[] = 'files.is_banned = 1';
        } elseif (($filters['status'] ?? '') === 'protected') {
            $conditions[] = $this->listColumn('has_password', "files.file_settings LIKE '%\"password\":%'") . ' = 1';
        }

        if (($filters['tag'] ?? '') !== '') {
            $conditions[] = 'files.tags IS NOT NULL AND files.tags LIKE :tag';
            $index = 'file_tags';
            $values[':tag'] = \Uploady\Tags::pattern($filters['tag']);
        }

        if (!empty($filters['request'])) {
            $conditions[] = 'files.request_id = :request';
            $values[':request'] = $filters['request'];
            // There are not many files, and they have their own index
            $index = '';
        }

        if ($filters['user_id'] !== '') {
            $conditions[] = 'files.user_id = :user_id';
            $values[':user_id'] = $filters['user_id'];
        }

        $this->db->prepare(
            "{$select} FROM files" . ($this->hasIndex($index) ? " FORCE INDEX ({$index})" : '')
                . ($filters['sort'] === 'owner' ? ' LEFT JOIN users ON users.user_id = files.user_id' : '')
                . ' WHERE ' . implode(' AND ', $conditions) . " {$end}"
        );

        foreach ($values as $key => $value) {
            $this->db->bind($key, $value, \PDO::PARAM_STR);
        }

        $this->db->execute();
    }

    /**
     * Get the type of a file
     *
     * @param string $filename
     *  The name of the file
     * @return string
     *  Return image, video, audio, document, archive or other
     */
    public function getType($filename): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        foreach (self::TYPES as $type => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return $type;
            }
        }

        return 'other';
    }

    /**
     * Get the icon of a file
     *
     * @param string $filename
     *  The name of the file
     * @return string
     *  Return the name of a Bootstrap icon
     */
    public function getIcon($filename): string
    {
        return [
            'image' => 'file-earmark-image',
            'video' => 'file-earmark-play',
            'audio' => 'file-earmark-music',
            'document' => 'file-earmark-text',
            'archive' => 'file-earmark-zip',
            'other' => 'file-earmark',
        ][$this->getType($filename)];
    }

    /**
     * Count the files of the last days
     *
     * @param int $days
     *  The number of days
     * @return int
     *  Return the number of files
     */
    public function countSince(int $days): int
    {
        $this->db->prepare("SELECT COUNT(*) AS total FROM files WHERE uploaded_at >= :start");
        $this->db->bind(":start", date('Y-m-d H:i:s', time() - $days * 24 * 3600), \PDO::PARAM_STR);
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Count the files of every day
     *
     * @param string $start
     *  The first day
     * @return array
     *  Return the number of files and their bytes with the dates as keys. Days without files
     *  are missing
     */
    public function countPerDay(string $start): array
    {
        $query = "SELECT DATE(uploaded_at) AS day, COUNT(*) AS total, %s AS bytes FROM files WHERE uploaded_at >= :start GROUP BY DATE(uploaded_at)";

        try {
            $this->runSince(sprintf($query, 'SUM(size)'), $start);
        } catch (\PDOException) {
            // The column is missing if the database could not be upgraded
            $this->runSince(sprintf($query, '0'), $start);
        }

        $days = [];

        foreach ($this->db->resultset() as $row) {
            $days[$row->day] = [(int) $row->total, (int) $row->bytes];
        }

        return $days;
    }

    /**
     * Run a query for the files since a day
     *
     * @param string $query
     *  The SQL code
     * @param string $start
     *  The first day
     * @return void
     */
    private function runSince(string $query, string $start): void
    {
        $this->db->prepare($query);
        $this->db->bind(":start", $start, \PDO::PARAM_STR);
        $this->db->execute();
    }

    /**
     * Count the files of every country
     *
     * @param string $start
     *  The first day
     * @return array
     *  Return the number of files with the country codes as keys, the highest first
     */
    public function countPerCountry(string $start): array
    {
        $country = $this->listColumn('country', self::COUNTRY);

        $this->runSince("SELECT {$country} AS code, COUNT(*) AS total FROM files WHERE uploaded_at >= :start GROUP BY code ORDER BY total DESC", $start);

        $countries = [];

        // The country of local addresses is not known
        foreach ($this->db->resultset() as $row) {
            if (isset($this->getCountries()[$row->code])) {
                $countries[$row->code] = (int) $row->total;
            }
        }

        return $countries;
    }
}
