<?php

namespace Uploady;

/**
 * Simple Class that handles user roles
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@protonmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */

class Role
{
    /**
     * Database
     *
     * @var Database
     */
    private $db;

    /**
     * User
     *
     * @var User
     */
    private $user;

    /**
     * Role class constructor
     **/
    public function __construct($db, $user)
    {
        $this->db = $db;
        $this->user = $user;
    }

    /**
     * Get all roles
     *
     * @return array|bool
     */
    public function getAll()
    {
        $this->db->prepare("SELECT * FROM roles");

        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Get all roles with the number of their users
     *
     * @return array
     *  Return the rows with user_count
     */
    public function getAllWithUsers(): array
    {
        $this->db->prepare(
            "SELECT roles.*, (SELECT COUNT(*) FROM users WHERE users.role = roles.id) AS user_count FROM roles ORDER BY roles.id"
        );
        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Check if a role can be deleted
     *
     * @param object $role
     *  A row of getAllWithUsers
     * @return bool
     *  Return false if it has users or if it is User, Guest or Admin, because the
     *  code uses their ids
     */
    public function canDelete($role): bool
    {
        return $role->id > 3 && $role->user_count == 0;
    }

    /**
     * Get a role
     *
     * @param string $role
     *  The role name
     * @return object|bool
     */

    public function get($role)
    {
        $this->db->prepare("SELECT * FROM roles WHERE id = :id");

        $this->db->bind(":id", $role, \PDO::PARAM_INT);

        $this->db->execute();

        return $this->db->single();
    }

    /**
     * Get the role of a user
     *
     * @param string $username
     *  The username
     * @return array|bool
     */
    public function getUserRole($username)
    {
        $user = $this->user->get($username);

        if ($user) {
            return $user->role;
        }

        return false;
    }

    /**
     * Check if a size limit can be used, because uploads fail if it can't be read
     *
     * @param string $size_limit
     *  The size limit, for example 150 MB
     * @return bool
     *  Return true if the size limit is valid
     */
    public function isValidSizeLimit($size_limit)
    {
        try {
            return (new \Farisc0de\PhpFileUploading\Utility())->sizeInBytes((string) $size_limit) > 0;
        } catch (\InvalidArgumentException $e) {
            return false;
        }
    }

    /**
     * Check if a storage limit can be used
     *
     * @param string $storage_limit
     *  The limit, for example 5 GB. An empty text means that there is no limit
     * @return bool
     *  Return true if the limit is valid
     */
    public function isValidStorageLimit($storage_limit)
    {
        return is_string($storage_limit) && ($storage_limit === '' || $this->isValidSizeLimit($storage_limit));
    }

    /**
     * Create a new role
     *
     * @param mixed $title
     *  The role name
     * @param string $size_limit
     *  The largest file
     * @param string $storage_limit
     *  The space for all files of a user, or an empty text
     * @return bool
     *  No return value
     */
    public function createRole($title, $size_limit, $storage_limit = '')
    {
        $this->db->prepare("INSERT INTO roles 
        (title, size_limit, storage_limit) VALUES (:title, :limit, :storage)");

        $this->db->bind(":title", $title, \PDO::PARAM_STR);
        $this->db->bind(":storage", $storage_limit, \PDO::PARAM_STR);
        $this->db->bind(":limit", $size_limit, \PDO::PARAM_STR);

        return $this->db->execute();
    }

    /**
     * Update a role
     *
     * @param mixed $title
     *  The role name
     * @param string $size_limit
     *  The largest file
     * @param string $storage_limit
     *  The space for all files of a user, or an empty text
     * @param mixed $id
     *  The role id
     * @return bool
     *  return true if the role is updated
     */
    public function updateRole($title, $size_limit, $storage_limit, $id)
    {
        $this->db->prepare("UPDATE roles SET
         title = :title, size_limit = :limit, storage_limit = :storage WHERE id = :id");

        $this->db->bind(":title", $title, \PDO::PARAM_STR);
        $this->db->bind(":storage", $storage_limit, \PDO::PARAM_STR);
        $this->db->bind(":limit", $size_limit, \PDO::PARAM_STR);
        $this->db->bind(":id", $id, \PDO::PARAM_INT);

        return $this->db->execute();
    }

    /**
     * Delete a role
     *
     * @param mixed $id
     *  The role id
     * @return bool
     *  return true if role is deleted
     */
    public function deleteRole($id)
    {
        $this->db->prepare("DELETE FROM roles WHERE id = :id");

        $this->db->bind(":id", $id, \PDO::PARAM_INT);

        return $this->db->execute();
    }
}
