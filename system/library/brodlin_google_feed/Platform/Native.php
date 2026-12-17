<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Platform;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\PrivateState;

final class Native {
    public static function family(string $version): int {
        $tested=['2.3.0.2'=>2,'3.0.5.1'=>3,'4.0.2.3'=>4];
        if(!isset($tested[$version]))throw new \RuntimeException('unsupported_native_version');return $tested[$version];
    }
    public static function connection(): \mysqli {
        foreach(['DB_DRIVER','DB_HOSTNAME','DB_USERNAME','DB_PASSWORD','DB_DATABASE','DB_PREFIX'] as $constant)
            if(!defined($constant))throw new \RuntimeException('native_configuration_missing');
        if(DB_DRIVER!=='mysqli')throw new \RuntimeException('unsupported_database_driver');
        try {$db=new \mysqli(DB_HOSTNAME,DB_USERNAME,DB_PASSWORD,DB_DATABASE,defined('DB_PORT')?(int)DB_PORT:3306);}
        catch(\Throwable $e){throw new \RuntimeException('source_connection_failed');}
        if($db->connect_errno)throw new \RuntimeException('source_connection_failed');$db->set_charset('utf8mb4');return $db;
    }
    public static function profiles(): array {
        if(!preg_match('/^[a-zA-Z0-9_]{0,40}$/D',DB_PREFIX))throw new \RuntimeException('invalid_database_prefix');
        $db=new Database(self::connection());
        try {
            $r=$db->select('SELECT value,serialized FROM `'.DB_PREFIX.'setting` WHERE store_id=0 AND code=\''.Profile::CODE.
                "' AND `key`='feed_brodlin_google_feed_profiles'");
            if(count($r)!==1||!$r[0]['serialized'])throw new \RuntimeException('module_profiles_not_configured');
            $profiles=json_decode($r[0]['value'],true);if(!is_array($profiles)||json_last_error()!==JSON_ERROR_NONE)throw new \RuntimeException('invalid_saved_profiles');
            return Profile::validateList($profiles);
        }finally {$db->close();}
    }
    public static function adapter(int $family,string $catalogRoot): Adapter {
        $root=PrivateState::plainDirectory($catalogRoot);
        $class=__NAMESPACE__.'\\Oc'.$family;
        if(!in_array($family,[2,3,4],true))throw new \RuntimeException('unsupported_platform');
        $url=defined('HTTPS_SERVER')?HTTPS_SERVER:(defined('HTTP_SERVER')?HTTP_SERVER:'');
        return new $class(self::connection(),DB_PREFIX,['store_url'=>$url,'image_root'=>$root.'/image/','language_root'=>$root.'/catalog/language/']);
    }
}
