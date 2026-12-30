<?php

namespace Uploady;

/**
 * a class that handles the database and PDO functions
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */

class Database
{
    /**
     * Database Host
     *
     * @var string
     */
    private $host = DB_HOST;
    /**
     * Database Username
     *
     * @var string
     */
    private $user = DB_USER;
    /**
     * Database Password
     *
     * @var string
     */
    private $pass = DB_PASS;
    /**
     * Database Name
     *
     * @var string
     */
    private $dbname = DB_NAME;
    /**
     * Database Connection
     *
     * @var \PDO
     */
    private $connection;
    /**
     * Database Connection Error
     *
     * @var string
     */
    private $error;
    /**
     * Database PDO Statment
     *
     * @var \PDOStatement|bool
     */
    private $stmt;
    /**
     * Check if the database is connected
     *
     * @var bool
     */
    private $dbconnected = false;

    /**
     * Database class constructor
     *
     * @return void
     */
    public function __construct()
    {
        try {
            $this->connect(true);

            if ($this->hasOldEncoding()) {
                $this->connect(false);
            }

            $this->dbconnected = true;
        } catch (\PDOException $e) {
            $this->error = $e->errorInfo[1];
        }
    }

    /**
     * Connect to the database
     *
     * @param bool $is_utf8
     *  False for a database that is not converted yet. Older versions of Uploady used the
     *  encoding of the server, and the texts are only readable in the same way
     * @return void
     */
    public function connect(bool $is_utf8): void
    {
        $this->connection = new \PDO(
            "mysql:host={$this->host};dbname={$this->dbname}" . ($is_utf8 ? ';charset=utf8mb4' : ''),
            $this->user,
            $this->pass,
            [
                \PDO::ATTR_PERSISTENT => true,
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ]
        );

        if ($is_utf8) {
            // Some servers ignore the encoding of the connection
            $this->connection->exec('SET NAMES utf8mb4');
        }
    }

    /**
     * Check if the texts still have the encoding of the server
     *
     * @return bool
     */
    private function hasOldEncoding(): bool
    {
        try {
            $version = $this->connection->query("SELECT setting_value FROM settings WHERE setting_key = 'db_version'")->fetchColumn();

            return (int) $version < DatabaseUpgrade::UTF8_VERSION;
        } catch (\PDOException) {
            // Uploady is not installed yet
            return false;
        }
    }

    /**
     * Get the Error Message
     *
     * @return string
     *  Returns the error message generated from PDOException
     */
    public function getError()
    {
        return $this->error;
    }

    /**
     * Check if the class is connected to the database
     *
     * @return bool
     *  Returns true if the class is connected to the database or false otherwise
     */
    public function isConnected()
    {
        return $this->dbconnected;
    }

    /**
     * Prepare the statement with SQL query
     *
     * @param string $query
     *  The SQL query you want to execute
     * @return void
     */
    public function prepare($query)
    {
        $this->stmt = $this->connection->prepare($query);
    }

    /**
     * Prepare the statement with SQL query
     *
     * @param string $query
     *  The SQL query you want to execute
     * @return void
     */
    public function query($query)
    {
        $this->stmt = $this->connection->query($query);
    }

    /**
     * Execute the prepared statement
     *
     * @return bool
     *  Returns true if the query is prepared query is executed successfully or false otherwise
     */
    public function execute()
    {
        return $this->stmt->execute();
    }

    /**
     * Execute a query without results
     *
     * @param mixed $query
     *  The SQL query you want to execute
     * @return mixed
     *  Returns the number of rows that were modified or deleted
     */
    public function exec($query)
    {
        return $this->connection->exec($query);
    }

    /**
     * Get the result set as an array of objects
     *
     * @return array
     *  Returns an array containing all of the remaining rows in the result set
     */
    public function resultset()
    {
        $data = $this->stmt->fetchAll(\PDO::FETCH_OBJ);
        return is_array($data) ? $data : array();
    }

    /**
     * Get the record row count
     *
     * @return int
     *  Returns the number of rows
     */
    public function rowCount()
    {
        $data = $this->stmt->rowCount();
        return is_int($data) ? $data : 0;
    }

    /**
     * Get a single record as an object
     *
     * @return object|false
     *  Returns an object that contains the information from a single record or false otherwise
     */
    public function single()
    {
        $data = $this->stmt->fetch(\PDO::FETCH_OBJ);
        return is_object($data) ? $data : false;
    }

    /**
     * Return the last inserted record id
     *
     * @return mixed
     *  Returns the last row id that was inserted into the database
     */
    public function lastInsertId()
    {
        return $this->connection->lastInsertId();
    }

    /**
     * Bind the values with the PDO statment
     *
     * @param string $param
     *  The query parameter you want bind to it
     * @param mixed $value
     *  The value you want to bind with the parameter
     * @param mixed $type
     *  The type of the parameter [optional]
     * @return void
     */
    public function bind($param, $value, $type = null)
    {
        if (is_null($type)) {
            switch (true) {
                case is_int($value):
                    $type = \PDO::PARAM_INT;
                    break;
                case is_bool($value):
                    $type = \PDO::PARAM_BOOL;
                    break;
                case is_null($value):
                    $type = \PDO::PARAM_NULL;
                    break;
                default:
                    $type = \PDO::PARAM_STR;
            }
        }

        $this->stmt->bindValue($param, $value, $type);
    }

    /**
     * Begin a transaction
     *
     * @return bool
     * @throws \PDOException
     */
    public function beginTransaction()
    {
        return $this->connection->beginTransaction();
    }

    /**
     * Commit a successfull transaction
     *
     * @return bool
     * @throws \PDOException
     */
    public function commit()
    {
        return $this->connection->commit();
    }

    /**
     * Rollback a failed transaction
     *
     * @return bool
     * @throws \PDOException
     */
    public function rollback()
    {
        return $this->connection->rollBack();
    }

    /**
     * Return the Database Name
     *
     * @return string
     */
    public function returnDbName()
    {
        return $this->dbname;
    }

    /**
     * Close the database connection
     *
     * @return void
     */
    public function __destruct()
    {
        $this->connection = null;
    }
}
