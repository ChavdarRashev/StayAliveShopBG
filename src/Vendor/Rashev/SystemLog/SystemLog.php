<?php

namespace Rashev\SystemLog;
use \PDO;

class SystemLog
{
    // Този клас се използва за дневник на събитята в дадена система. Записват се избрани събития, които манупилират базата дании - INSERT, UPDATE, DELETE
// Класа пази историята на тези събития , като SQL заявки
// Когато се използва, PDO prepare sql statement за да се извлече SQL се използва interpolateQueryметода interpolateQuery(). Повече информация   http://stackoverflow.com/questions/210564/getting-raw-sql-query-string-from-pdo-prepared-statements
// За да работи горния метод винаги SQL заявките се правят в PDO формат, като за bind се използва символа "?", а не име.
// Класа работи с две таблици в базата данни history_log  и history_json :



    private $dataBaseObject;

    function __construct($db)
    {
        $this->dataBaseObject=$db;
    }

    //Използва се в системи където в log-a се вписва SQL-a от PDO прави SQL
    public function interpolateQuery($query, $params) {
        $keys = array();
        $values = $params;

        # build a regular expression for each parameter
        foreach ($params as $key => $value) {
            if (is_string($key)) {
                $keys[] = '/:'.$key.'/';
            } else {
                $keys[] = '/[?]/';
            }

            if (is_string($value))
                $values[$key] = "'" . $value . "'";

            if (is_array($value))
                $values[$key] = implode(',', $value);

            if (is_null($value))
                $values[$key] = 'NULL';
        }

        $query = preg_replace($keys, $values, $query, 1, $count);

        return $query;
    }

    //Този метод прави пълен дневник на събитията за всички извършени действия - кой потребител кога какво действие е извършил _ Insert, Update, Delete
    // Този дневник дава пълната информация за историята на даден обект
    public function insertLog($object_type_id, $object_id, $inherit_id, $json,  $time, $user, $ip_real,$ip_private)
    {

        try {

            // prepare
            // prepare the SQL statement


            $stmt = $this->dataBaseObject->prepare("INSERT INTO `history_sql` 
    (															`object_type_id`,
																	`object_id`,
																	`inherit_id`,
																	`sql`,
																	`time`,
																	`user`,
																	`ip_real`,
																	`ip_private`
																	) 
   
    VALUES (											?,
																	?,
																	?,
																	?,
																	?,
																	?,
																	?,
																	?																
																	)");

            // bind the paramaters

            $time = date('Y-m-d H:i:s');

            $json=json_encode($json, JSON_UNESCAPED_UNICODE);
            $stmt->bindParam(1, $object_type_id, PDO::PARAM_INT);
            $stmt->bindParam(2, $object_id, PDO::PARAM_INT);
            $stmt->bindParam(3, $inherit_id, PDO::PARAM_INT);
            $stmt->bindParam(4, $json, PDO::PARAM_STR);
            $stmt->bindParam(5, $time, PDO::PARAM_STR, 19);
            $stmt->bindParam(6, $user, PDO::PARAM_STR, 100);
            $stmt->bindParam(7, $ip_real, PDO::PARAM_STR, 45);
            $stmt->bindParam(8, $ip_private, PDO::PARAM_STR, 45);





            // execute the prepared statement
            $stmt->execute();
            //$pdo_query=$stmt->queryString;
            //$arg_list = func_get_args();
            //echo ($this->interpolateQuery($pdo_query, $arg_list));

            //$errors = $stmt->errorInfo();
            //var_dump($errors);


        }

        catch(PDOException $e)
        {
            echo $e->getMessage();
        }

    }

    //Този метод прави опростен дневник на събитията - кой потребител, кога, коя страница от системата е посетил
    public function simpleLog ($session_id ,$user, $page, $descrition=null)
    {
        try {

            // prepare
            // prepare the SQL statement

            $ip_real=$_SERVER['REMOTE_ADDR'];
            if(isset($_SERVER['HTTP_X_FORWARDED_FOR'])) $ip_private=$_SERVER['HTTP_X_FORWARDED_FOR'];

            $stmt = $this->dataBaseObject->prepare("INSERT INTO `history_log` 
    (															`session_id`,
																	`user_name`,
																	`page`,
																	`time`,
																	`ip_real`,
																	`ip_private`,
                                                                    `description`
																	) 
   
    VALUES (											?,
																	?,
																	?,
																	?, 
																	?,
																	?,
                                                                    ?
																	)");

            // bind the paramaters

            $time = date('Y-m-d H:i:s');


            $stmt->bindParam(1, $session_id, PDO::PARAM_STR, 40);
            $stmt->bindParam(2, $user, PDO::PARAM_STR, 60);
            $stmt->bindParam(3, $page, PDO::PARAM_STR, 255);
            $stmt->bindParam(4, $time, PDO::PARAM_STR, 19);
            $stmt->bindParam(5, $ip_real, PDO::PARAM_STR, 45);
            $stmt->bindParam(6, $ip_private, PDO::PARAM_STR, 45);
            $stmt->bindParam(7, $descrition, PDO::PARAM_STR, 200);


            // execute the prepared statement
            $stmt->execute();
            //$pdo_query=$stmt->queryString;
            //$arg_list = func_get_args();
            //echo ($this->interpolateQuery($pdo_query, $arg_list));

            //$errors = $stmt->errorInfo();
            //var_dump($errors);


        }

        catch(PDOException $e)
        {
            echo $e->getMessage();
        }
    }


}

?>