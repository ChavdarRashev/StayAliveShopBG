<?php

namespace Rashev\Database;
use \PDO;
use \PDOException;

class DatabaseConnector
{
    private $db_host;
    private $db_name;
    private $db_user;
    private $db_pass;
    private ?string $errorMessage = null;  // Property to store the error message


    function __construct($host, $dbname, $user, $pass) {
        $this->db_host = $host;
        $this->db_name = $dbname;
        $this->db_user = $user;
        $this->db_pass = $pass;
    }

    /**
     * Attempts to create a PDO connection.
     *
     * @return PDO|null Returns a PDO object on success, or null on failure.
     */
    public function getConnector(): ?PDO
    {
        try {
            # MySQL with PDO_MYSQL
            $db = new PDO("mysql:host=$this->db_host;dbname=$this->db_name;charset=utf8mb4", $this->db_user, $this->db_pass);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db -> exec("set names utf8mb4");
            return  $db;

        }
        catch(PDOException $e)
        {
           $this->errorMessage = $e->getMessage();
            return  null;
        }

    }

    /**
     * Gets the error message if the connection fails.
     *
     * @return string|null The error message or null if there is no error.
     */
    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }



}