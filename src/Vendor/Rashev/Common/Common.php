<?php

namespace Rashev\Common;
use DateTime;
class Common
{
	

// Get current url
public static function get_current_url($strip = true) {
    // filter function
    $filter = function($input, $strip) {
        $input = urldecode($input);
        $input = str_ireplace(array("\0", '%00', "\x0a", '%0a', "\x1a", '%1a'), '', $input);
        if ($strip) {
            $input = strip_tags($input);
        }
        $input = htmlentities($input, ENT_QUOTES, 'UTF-8'); // or whatever encoding you use...
        return trim($input);
    };

    $url = array();
    // set protocol
    $url['protocol'] = 'http://';
    if (isset($_SERVER['HTTPS']) && (strtolower($_SERVER['HTTPS']) === 'on' || $_SERVER['HTTPS'] == 1)) {
        $url['protocol'] = 'https://';
    } elseif (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) {
        $url['protocol'] = 'https://';
    }
    // set host
    $url['host'] = $_SERVER['HTTP_HOST'];
    // set request uri in a secure way
    $url['request_uri'] = $filter($_SERVER['REQUEST_URI'], $strip);
    return join('', $url);
}


// method getTimestamp return time in milesecond.
public static function getTimestamp(){ 
    $seconds = microtime(true); // false = int, true = float 
    return round( ($seconds * 1000) ); 
} 

//This method return same UTF8 string but with first charactre in capital letter 
public static function ucfirst_utf8($stri){ 
if($stri[0]>="\xc3")
     return (($stri[1]>="\xa0")?
     ($stri[0].chr(ord($stri[1])-32)):
     ($stri[0].$stri[1])).substr($stri,2);
else return ucfirst($stri); 
}
 
// method lowerCaseFirmName return name in lover casе witth first capital letter
public static function lowerCaseFirmName($name){ 
    $name=mb_strtolower($name, 'UTF-8');
    $name=Common::ucfirst_utf8($name);
    return $name; 
}

public function str_makerand ($minlength, $maxlength, $useupper, $usespecial, $usenumbers) 
{ 
/*  
Кода е взет от -  http://codewalkers.com/seecode/279.html

Author: Peter Mugane Kionga-Kamau 
http://www.pmkmedia.com 

Description: string str_makerand(int $minlength, int $maxlength, bool $useupper, bool $usespecial, bool $usenumbers)  
returns a randomly generated string of length between $minlength and $maxlength inclusively. 

Notes:  
- If $useupper is true uppercase characters will be used; if false they will be excluded. 
- If $usespecial is true special characters will be used; if false they will be excluded. 
- If $usenumbers is true numerical characters will be used; if false they will be excluded. 
- If $minlength is equal to $maxlength a string of length $maxlength will be returned. 
- Not all special characters are require_onced since they could cause parse errors with queries.  

Modify at will. 
*/ 
    $charset = "abcdefghijklmnopqrstuvwxyz"; 
    if ($useupper)   $charset .= "ABCDEFGHIJKLMNOPQRSTUVWXYZ"; 
    if ($usenumbers) $charset .= "0123456789"; 
    if ($usespecial) $charset .= "~@#$%^*()_+-={}|][";   // Note: using all special characters this reads: "~!@#$%^&*()_+`-={}|\\]?[\":;'><,./"; 
    if ($minlength > $maxlength) $length = mt_rand ($maxlength, $minlength); 
    else                         $length = mt_rand ($minlength, $maxlength); 
    for ($i=0; $i<$length; $i++) $key .= $charset[(mt_rand(0,(strlen($charset)-1)))]; 
    return $key; 
} 

//from PHP to JavaScript array
public static function retunJavaScriptArray ($arr, $javaScriptArrayName){
	for ($i=0; $i<count($arr); $i++)
	{
	 $javaScript.=$javaScriptArrayName."[$i] = '".$arr[$i]."';\n";
	}
	return $javaScript;
}

//Convert SQL date format YYYY-MM_DD to BG format DD.MM.YYYY
public static function convertDateToBgFormat ($dateInput) {
$date = new DateTime($dateInput);
$format_date= $date->format('d.m.Y');
return $format_date;
}

//Convert SQL date format YYYY-MM_DD to BG format DD.MM.YYYY
    public static function convertTimeToBgFormat ($dateInput) {
        $date = new DateTime($dateInput);
        $format_date= $date->format('d.m.Y H:i:s');
        return $format_date;
    }

//Convert BG date format DD.MM.YYYY to BG format YYYY-MM_DD
public static function convertTimeToSQLFormat ($dateInput) {
$date = new DateTime($dateInput);
$format_date= $date->format('Y-m-d');
return $format_date;
}

//Подава се стринг, който се изчиства oт нови редове, табове, ескейпва се и се връща стринг, който не дава грешки при JavaScript обаботката JSON.parse()
public static function  JSONstringSanitize ($str)
{
    $result_string=preg_replace('/\s+/S', " ", $str); //Чисти нови редове , табулации и др
    //$result_string=addslashes($result_string);  //Слага слашове (ескейпва) пред кавички, двойни кавички слаш и т.н

    return $result_string;
}

}

?>