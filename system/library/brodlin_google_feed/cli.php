<?php
declare(strict_types=1);
// Catalog work never runs from a storefront request.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/bootstrap.php';
use Brodlin\GoogleFeed\Core\Catalog;
use Brodlin\GoogleFeed\Core\PrivateState;
use Brodlin\GoogleFeed\Core\XmlPublisher;
use Brodlin\GoogleFeed\Core\Reports;
use Brodlin\GoogleFeed\Platform\Native;
use Brodlin\GoogleFeed\Api\Client;
use Brodlin\GoogleFeed\Api\Sync;

try {
    $options=[];
    foreach(array_slice($argv,1) as $arg) {
        if(!preg_match('/^--(root|private|profile|dry-run|publish|sync)(?:=(.*))?$/D',$arg,$m)||isset($options[$m[1]]))
            throw new RuntimeException('invalid_cli_arguments');
        $options[$m[1]]=$m[2]??true;
    }
    if(count(array_intersect(['dry-run','publish','sync'],array_keys($options)))!==1)throw new RuntimeException('choose_one_cli_action');
    foreach(['root','private','profile'] as $field)if(!isset($options[$field])||!is_string($options[$field])||$options[$field]==='')throw new RuntimeException('cli_configuration_required');
    if(PHP_INT_SIZE<8||version_compare(PHP_VERSION,'7.4.0','<'))throw new RuntimeException('unsupported_php_runtime');
    foreach(['mysqli','xmlwriter','xmlreader','json','fileinfo'] as $extension)if(!extension_loaded($extension))throw new RuntimeException('missing_runtime_extension');
    $root=PrivateState::plainDirectory(rtrim($options['root'],'/\\'));$config=$root.'/config.php';PrivateState::plainFile($config);
    if(!is_file($config)||!is_file($root.'/index.php'))throw new RuntimeException('native_configuration_missing');
    $index=file_get_contents($root.'/index.php');
    if(!preg_match("/define\\('VERSION',\\s*'([^']+)'/",$index,$version))throw new RuntimeException('native_version_missing');
    $family=Native::family($version[1]);require $config;
    $profile=null;foreach(Native::profiles() as $candidate)if($candidate['id']===$options['profile'])$profile=$candidate;
    if($profile===null)throw new RuntimeException('unknown_profile');
    $state=new PrivateState($options['private'],$root);
    if(isset($options['sync'])&&$profile['mode']!=='api')throw new RuntimeException('api_mode_required');
    $catalog=new Catalog(Native::adapter($family,$root),$profile);
    try {
        if($profile['mode']==='api') {
            if(isset($options['publish']))throw new RuntimeException('transport_mismatch');
            $sync=new Sync($state,Client::authorized($state,rtrim($options['private'],'/\\').'/key',$profile));
            $result=isset($options['sync'])?$sync->run($catalog->entries(),$profile,$profile['api_batch']):
                $sync->preview($catalog->entries(),$profile)+['published'=>false];
        }else $result=(new XmlPublisher($state))->build($catalog->entries(),$catalog->context(),isset($options['publish']));
    }
    finally {$catalog->close();}
    echo json_encode(Reports::status($result),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";exit(isset($result['error'])?1:0);
}catch(Throwable $error) {
    $code=$error->getMessage();if(!preg_match('/^[a-z][a-z0-9_]{0,79}$/D',$code))$code='operation_failed';
    echo json_encode(['error'=>$code,'published'=>false]),"\n";exit(1);
}
