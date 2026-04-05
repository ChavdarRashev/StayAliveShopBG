<?php

namespace Rashev\Common;
use \PDO;

class WebObject
{

    private $dataBaseObject;
    private $table;
    private $errorLogObject;

    function __construct($db, $table, $log)
    {
        $this->dataBaseObject=$db;
        $this->table=$table;
        $this->errorLogObject = $log;

    }

    public function addObject ($type, $author, $description, $title, $text, $lat, $lng)
    {
        $url=$this->buildURL ($title);
        $date_now=date("Y-m-d G:i:s");
        $plain_text=strip_tags($text);
        try {

            // prepare
            // prepare the SQL statement

            $stmt = $this->dataBaseObject->prepare("INSERT INTO $this->table (date, type, title, url, author, description, text, plain_text, latitude, longitude, position) VALUES (:date, :type, :title, :url, :author, :description, :text, :plain_text, :latitude, :longitude, :position)");

            // bind the paramaters
            $stmt->bindParam(':date', $date_now, PDO::PARAM_STR, 30);
            $stmt->bindParam(':type', $type, PDO::PARAM_INT);
            $stmt->bindParam(':title', $title, PDO::PARAM_STR, 300);
            $stmt->bindParam(':url', $url, PDO::PARAM_STR, 600);
            $stmt->bindParam(':author', $author, PDO::PARAM_STR, 100);
            $stmt->bindParam(':description', $description, PDO::PARAM_STR);
            $stmt->bindParam(':text', $text, PDO::PARAM_STR);
            $stmt->bindParam(':plain_text', $plain_text, PDO::PARAM_STR);
            $stmt->bindParam(':latitude', $lat, PDO::PARAM_STR);
            $stmt->bindParam(':longitude', $lng, PDO::PARAM_STR);
            $position = 0;
            $stmt->bindParam(':position', $position, PDO::PARAM_INT);

            // execute the prepared statement
            $stmt->execute();
            $lastInsertId=$this->dataBaseObject->lastInsertId();

            if (isset($stmt->errorInfo()[2])) {$this->returnError .=$stmt->errorInfo()[2];}
            else {
                //system log
                $pdo_query=$stmt->queryString;
                $arg_list = array($date_now,$type, $title, $url,$author,$description, $text, $plain_text,$lat, $lng);

                $query = $this->errorLogObject->interpolateQuery($pdo_query, $arg_list);

                $time = date('Y-m-d H:i:s');
                if (isset($_SERVER['REMOTE_ADDR'])) $ip_real = $_SERVER['REMOTE_ADDR'];
                else $ip_real = null;
                if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) $ip_private = $_SERVER['HTTP_X_FORWARDED_FOR'];
                else $ip_private = null;

                $this->errorLogObject->insertLog(2, $lastInsertId, 0, $query, $time, $_SESSION['user'], $ip_real, $ip_private);
                //end of system log
            }



            return $lastInsertId;

        }

        catch (Exception $e) {
            $err="Грешка. Запис не е направен! ";
            $this->error = FULL_ERROR_DISPLAY ? $err.$e : $err;
            if (LOG_ERROR) { $this->errorLogObject->WriteLog($err.$e,  $_SESSION['username'], LOG_ERROR_FILE); }
        }

    }


    private function buildURL(string $name): string
    {
        // Transliteration map: Bulgarian Cyrillic → Latin
        $cyrillic = [
            'а','б','в','г','д','е','ж','з','и','й','к','л','м',
            'н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ',
            'ъ','ь','ю','я',
            'А','Б','В','Г','Д','Е','Ж','З','И','Й','К','Л','М',
            'Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ',
            'Ъ','Ь','Ю','Я',
        ];
        $latin = [
            'a','b','v','g','d','e','zh','z','i','y','k','l','m',
            'n','o','p','r','s','t','u','f','h','ts','ch','sh','sht',
            'a','y','yu','ya',
            'A','B','V','G','D','E','Zh','Z','I','Y','K','L','M',
            'N','O','P','R','S','T','U','F','H','Ts','Ch','Sh','Sht',
            'A','Y','Yu','Ya',
        ];

        $url = str_replace($cyrillic, $latin, $name);

        // Replace whitespace and special characters with hyphens or remove them
        $url = str_replace([' ', '+', '/', '&'], '-', $url);
        $url = str_replace(['"', "'", '?', ',', '!', '(', ')', '[', ']', '#'], '', $url);

        // Collapse multiple consecutive hyphens into one
        $url = preg_replace('/-{2,}/', '-', $url);

        // Trim leading/trailing hyphens
        $url = trim($url, '-');

        return $url;
    }


    public function getObjectByURL ($url) {
        //$url="Marbles-Camper's-Best-Friend";
        //$url=urldecode($url);
        //$url=str_replace(" ", "+", $url);
        $arr=[];
        try {
            $query = "SELECT  title, description, text, latitude, longitude, id, language  FROM $this->table WHERE del='0' and URL=?";
            //echo ($url."<br />");
            //echo ($query."<br />");
            $sql = $this->dataBaseObject->prepare($query);
            $sql->bindValue(1, $url, PDO::PARAM_STR);
            $sql->execute();
            //$errors = $sql->errorInfo();
            //var_dump($errors);

            foreach ($sql as $row) {
                $arr['title'] = $row[0];
                $arr['description'] = $row[1];
                $arr['text'] = $row[2];
                $arr['latitude'] = $row[3];
                $arr['longitude'] = $row[4];
                $arr['id'] = $row[5];
                $arr['lang'] = $row[6];
            }
        }
        catch (Exception $e) {
            $err="Грешка. Не могат да бъдат извлечени данни! ";
            $this->error = FULL_ERROR_DISPLAY ? $err.$e : $err;
            if (LOG_ERROR) { $this->errorLogObject->WriteLog($err.$e,  $_SESSION['username'], LOG_ERROR_FILE); }
        }

        //var_dump($arr[id]);
        return $arr;      //$arr is multidimesional array
    }


    public function getObjectList($type) {

        $query="SELECT  title, url, description, latitude, longitude, id, position, type, text   FROM $this->table WHERE del='0' AND type=? ORDER BY id";

        $sql = $this->dataBaseObject->prepare($query);
        $sql->bindValue(1, (int)$type, PDO::PARAM_INT);
        $sql->execute();
        $errors = $sql->errorInfo();
        // var_dump($errors);

        $i=0;
        foreach ($sql as $row)
        {
            $arr[$i]['title']=$row[0];
            $arr[$i]['url']=$row[1];
            $arr[$i]['description']=$row[2];
            $arr[$i]['latitude']=$row[3];
            $arr[$i]['longitude']=$row[4];
            $arr[$i]['id']=$row[5];
            $arr[$i]['position']=$row[6];
            $arr[$i]['type']=$row[7];
            $arr[$i]['text']=$row[8];
            $i++;
        }

        //var_dump($arr[id]);
        return $arr;      //$arr is multidimesional array
    }


    public function getObjectList2($type) {

        $query="SELECT  title, url, description, latitude, longitude, id, position, type, text   FROM $this->table WHERE del='0' AND type=? ORDER BY id DESC";

        $sql = $this->dataBaseObject->prepare($query);
        $sql->bindValue(1, (int)$type, PDO::PARAM_INT);
        $sql->execute();
        $errors = $sql->errorInfo();
        // var_dump($errors);

        $i=0;
        foreach ($sql as $row)
        {
            $arr[$i]['title']=$row[0];
            $arr[$i]['url']=$row[1];
            $arr[$i]['description']=$row[2];
            $arr[$i]['latitude']=$row[3];
            $arr[$i]['longitude']=$row[4];
            $arr[$i]['id']=$row[5];
            $arr[$i]['position']=$row[6];
            $arr[$i]['type']=$row[7];
            $arr[$i]['text']=$row[8];
            $i++;
        }

        //var_dump($arr[id]);
        return $arr;      //$arr is multidimesional array
    }

    public function getMaxPositionByType($type) {
        $query="SELECT MAX(position) FROM `object` WHERE type=?";

        $sql = $this->dataBaseObject->prepare($query);
        $sql->bindValue(1, (int)$type, PDO::PARAM_INT);
        $sql->execute();
        $errors = $sql->errorInfo();
        // var_dump($errors);

        foreach ($sql as $row)
        {
            $max_position=$row[0];

        }

        $query="SELECT count(position) FROM `object` WHERE type=? and del='0'";

        $sql = $this->dataBaseObject->prepare($query);
        $sql->bindValue(1, (int)$type, PDO::PARAM_INT);
        $sql->execute();
        $errors = $sql->errorInfo();
        // var_dump($errors);


        foreach ($sql as $row)
        {
            $max_position1=$row[0];
        }


        if ( $max_position1 > $max_position) return  $max_position1;
        else   return $max_position;
    }


    public function updateObject ($id, $author, $description, $title, $text, $lat, $lng, $type)
    {
        $url=$this->buildURL ($title);
        $date_now=date("Y-m-d G:i:s");
        $plain_text=strip_tags($text);
        try {

            // prepare
            // prepare the SQL statement


            $stmt = $this->dataBaseObject->prepare("UPDATE $this->table SET date='".$date_now."', title=:title, url=:url, author=:author, description=:description, text=:text, plain_text=:plain_text, latitude=:latitude, longitude=:longitude WHERE id=:id");

            // bind the paramaters
            $stmt->bindParam(':title', $title, PDO::PARAM_STR, 300);
            $stmt->bindParam(':url', $url, PDO::PARAM_STR, 600);
            $stmt->bindParam(':author', $author, PDO::PARAM_STR, 100);
            $stmt->bindParam(':description', $description, PDO::PARAM_STR);
            $stmt->bindParam(':text', $text, PDO::PARAM_STR);
            $stmt->bindParam(':plain_text', $plain_text, PDO::PARAM_STR);
            $stmt->bindParam(':latitude', $lat, PDO::PARAM_STR);
            $stmt->bindParam(':longitude', $lng, PDO::PARAM_STR);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);

            // execute the prepared statement
            $stmt->execute();


            $errors = $stmt->errorInfo();
            //var_dump($errors);
            if (isset($stmt->errorInfo()[2])) {$this->returnError .=$stmt->errorInfo()[2];}
            else {
                //system log
                $pdo_query=$stmt->queryString;
                $arg_list = array($date_now,$type, $title, $url,$author,$description, $text, $plain_text,$lat, $lng);

                $query = $this->errorLogObject->interpolateQuery($pdo_query, $arg_list);

                $time = date('Y-m-d H:i:s');
                if (isset($_SERVER['REMOTE_ADDR'])) $ip_real = $_SERVER['REMOTE_ADDR'];
                else $ip_real = null;
                if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) $ip_private = $_SERVER['HTTP_X_FORWARDED_FOR'];
                else $ip_private = null;

                $this->errorLogObject->insertLog($type, $id, 0, $query, $time, $_SESSION['user'], $ip_real, $ip_private);
                //end of system log
            }

            return true;

        }

        catch(PDOException $e)
        {
            echo $e->getMessage();
        }

    }


    public function  delObject($id, $author)
    {
        $date_now=date("Y-m-d G:i:s");

        try {
            // prepare
            // prepare the SQL statement
            $stmt = $this->dataBaseObject->prepare("UPDATE $this->table SET del_date='".$date_now."', del_admin=:author, del='1' WHERE id=:id");

            // bind the paramaters

            $stmt->bindParam(':author', $author, PDO::PARAM_STR, 100);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);

            // execute the prepared statement
            $stmt->execute();


            $errors = $stmt->errorInfo();
            //var_dump($errors);

            return true;

        }

        catch (Exception $e) {
            $err="Грешка. Запис не е направен! ";
            $this->error = FULL_ERROR_DISPLAY ? $err.$e : $err;
            if (LOG_ERROR) { $this->errorLogObject->WriteLog($err.$e,  $_SESSION['username'], LOG_ERROR_FILE); }
        }
    }

    public function search ($search_string, $type)
    {
        // Append * for prefix matching in BOOLEAN MODE (e.g. "web" matches "website").
        // Requires FULLTEXT index on object(title, plain_text):
        //   ALTER TABLE object ADD FULLTEXT INDEX ft_search (title, plain_text);
        $ft_string = $search_string . '*';

        if($type=="") // Търсене в целия сайт
        {
            $sql = $this->dataBaseObject->prepare("SELECT object.title,
                                                         object.url,
                                                         object.description,
                                                         object_type.typeName
                                               FROM object, object_type
                                               WHERE MATCH(object.title, object.plain_text) AGAINST (? IN BOOLEAN MODE)
                                               AND object.type=object_type.id AND object.del='0'");
            $sql->bindValue(1, $ft_string, PDO::PARAM_STR);
            $sql->execute();
        }
        else
        {
            $sql = $this->dataBaseObject->prepare("SELECT object.title,
                                                         object.url,
                                                         object.description,
                                                         object_type.typeName
                                               FROM object, object_type
                                               WHERE MATCH(object.title, object.plain_text) AGAINST (? IN BOOLEAN MODE)
                                               AND object.type=object_type.id AND object.del='0' AND object.type=?");
            $sql->bindValue(1, $ft_string, PDO::PARAM_STR);
            $sql->bindValue(2, $type, PDO::PARAM_STR);
            $sql->execute();
        }
        $i=0;
        foreach ($sql as $row)
        {
            $arr[$i][title]=$row[0];
            $arr[$i][url]=$row[1];
            $arr[$i][description]=$row[2];
            $arr[$i][type_name]=$row[3];
            $i++;
        }

        //var_dump($arr[id]);
        return $arr;      //$arr is multidimesional array


    }

    public function getObjectNameType ($type)
    {

        $sql = $this->dataBaseObject->prepare("SELECT typeName FROM object_type WHERE id=?  ");
        $sql->bindValue(1, $type, PDO::PARAM_INT);
        $sql->execute();


        foreach ($sql as $row)
        {
            $typeName=$row[0];
        }

        //var_dump($arr[id]);
        return $typeName;
    }

    private function getPosition ($object_id)
    {
        $query_string1="SELECT  position 
	  	    FROM object WHERE id=$object_id";
        $sql1 = $this->dataBaseObject->prepare($query_string1);
        $sql1->execute();
        //$errors = $sql->errorInfo();
        //var_dump($errors);
        foreach ($sql1 as $row1)
        {
            $position=$row1[0];
        }
        return ($position);
    }

    public function updateAllObjectsPosition ($object_id, $position, $type)  // Този метод се вика веднага преди горния updateItemPosition - всички стоки от дадената категрия, които са с позиция равна или по-голяма от подадената позицията им се качва с една нагоре
    {
        $old_position=$this->getPosition ($object_id);

        if ($position<$old_position and $position!=0)
        {
            // UPDATE на позицията, на която се визуализра стоката в публичната част
            $sql= "UPDATE object SET position = position+1  WHERE position>=:position AND position<:old_position AND position!='0' AND type=:type";
            $q = $this->dataBaseObject-> prepare($sql);
            $result=$q -> execute (array (
                ':old_position'=>$old_position,
                ':position'=>$position,
                ':type'=>$type
            ));
            $this->updateObjectPosition ($object_id, $position);
        }

        if ($position>$old_position and $old_position!=0)
        {
            $sql= "UPDATE object SET position = position-1  WHERE position>:old_position AND position<=:position AND position!='0' AND type=:type";
            $q = $this->dataBaseObject-> prepare($sql);
            $result=$q -> execute (array (
                ':old_position'=>$old_position,
                ':position'=>$position,
                ':type'=>$type
            ));
            $this->updateObjectPosition ($object_id, $position);
        }

        if ($old_position==0 AND $position>0)
        {
            // UPDATE на позицията, на която се визуализра стоката в публичната част
            $sql= "UPDATE object SET position = position+1  WHERE position>=:position  AND position!='0' AND type=:type";
            $q = $this->dataBaseObject-> prepare($sql);
            $result=$q -> execute (array (
                ':position'=>$position,
                ':type'=>$type
            ));
            $this->updateObjectPosition ($object_id, $position);
        }

        if ($position==0)
        {
            $sql= "UPDATE object SET position = position-1  WHERE position>:old_position  AND position!='0' AND type=:type";
            $q = $this->dataBaseObject-> prepare($sql);
            $result=$q -> execute (array (
                ':old_position'=>$old_position,
                ':type'=>$type
            ));
            $this->updateObjectPosition ($object_id, $position);
        }


        return true;
    }

    public function updateObjectPosition ($objet_id, $position)
    {
        // UPDATE на позицията, на която се визуализра стоката в публичната част
        $sql= "UPDATE object SET position=:position WHERE id=:objet_id";
        $q = $this->dataBaseObject-> prepare($sql);
        $result=$q -> execute (array (
            ':position'=>$position,
            ':objet_id'=>$objet_id
        ));

        return true;
    }
}