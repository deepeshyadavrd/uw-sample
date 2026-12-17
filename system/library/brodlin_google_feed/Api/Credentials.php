<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\PrivateState;

final class Credentials {
    private $state; private $keyDirectory;
    public function __construct(PrivateState $state,string $keyDirectory) {$this->state=$state;$this->keyDirectory=$state->privateDirectory($keyDirectory);}
    private function key(bool $create): string {
        $path=$this->keyDirectory.'/installation.key';PrivateState::plainFile($path);
        if(!is_file($path)) {
            if(!$create)throw new \RuntimeException('encryption_key_missing');
            $h=@fopen($path,'xb');
            if($h){@chmod($path,0600);try {if(fwrite($h,random_bytes(32))!==32||!fflush($h))throw new \RuntimeException('key_write_failed');}finally {fclose($h);}}
            elseif(!is_file($path))throw new \RuntimeException('key_write_failed');
        }
        $key=file_get_contents($path);if(strlen($key)!==32)throw new \RuntimeException('invalid_encryption_key');return $key;
    }
    public function seal(string $id,array $value): array {
        $this->state->profilePath($id);if(!extension_loaded('openssl'))throw new \RuntimeException('openssl_required');
        $json=json_encode($value,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);if(strlen($json)>65536)throw new \InvalidArgumentException('credentials_too_large');
        $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($json,'aes-256-gcm',$this->key(true),OPENSSL_RAW_DATA,$iv,$tag,'brodlin-feed:'.$id,16);
        if($cipher===false)throw new \RuntimeException('credential_encryption_failed');
        return ['version'=>1,'iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'cipher'=>base64_encode($cipher)];
    }
    public function open(string $id,array $envelope): array {
        $this->state->profilePath($id);
        $iv=base64_decode($envelope['iv']??'',true);$tag=base64_decode($envelope['tag']??'',true);$cipher=base64_decode($envelope['cipher']??'',true);
        if(($envelope['version']??0)!==1||$iv===false||strlen($iv)!==12||$tag===false||strlen($tag)!==16||$cipher===false)throw new \RuntimeException('credential_authentication_failed');
        $plain=openssl_decrypt($cipher,'aes-256-gcm',$this->key(false),OPENSSL_RAW_DATA,$iv,$tag,'brodlin-feed:'.$id);
        if($plain===false)throw new \RuntimeException('credential_authentication_failed');
        $value=json_decode($plain,true);if(!is_array($value)||json_last_error()!==JSON_ERROR_NONE)throw new \RuntimeException('invalid_credentials');return $value;
    }
    public function load(string $id): array {$stored=$this->state->readJson($id,'credentials.json');return $stored===null?[]:$this->open($id,$stored);}
    public function save(string $id,array $input): void {
        $allowed=['client_id','client_secret','refresh_token','access_token','expires_at','redirect_uri','service_account','token_kind','token_project'];
        if(array_diff(array_keys($input),$allowed))throw new \InvalidArgumentException('unknown_credential_field');
        $value=$this->load($id);
        foreach($input as $key=>$item) {
            if($key==='expires_at') {if(!is_int($item)||$item<0)throw new \InvalidArgumentException('invalid_credentials');$value[$key]=$item;continue;}
            if(!is_string($item)||strlen($item)>32768||strpos($item,"\0")!==false)throw new \InvalidArgumentException('invalid_credentials');
            if($item===''||$item==='********')continue;
            if(in_array($key,['client_id','client_secret','redirect_uri','service_account'],true)&&isset($value[$key])&&$value[$key]!==$item) {
                foreach(['access_token','expires_at','token_kind','token_project'] as $cached)unset($value[$cached]);
                if($key!=='service_account')unset($value['refresh_token']);
            }
            if($key==='redirect_uri') {
                $u=parse_url($item);
                if(!$u||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['fragment'])||isset($u['user'])||isset($u['pass'])||preg_match('/[\x00-\x20\x7f]/',$item))throw new \InvalidArgumentException('invalid_oauth_redirect');
            }
            $value[$key]=$item;
        }
        $this->state->writeJson($id,'credentials.json',$this->seal($id,$value));
    }
    public function disconnect(string $id): void {$this->state->writeJson($id,'credentials.json',$this->seal($id,[]));}
    public function masked(string $id): array {
        $value=$this->load($id);$out=['configured'=>!empty($value)];
        foreach(['client_id','redirect_uri'] as $key)if(isset($value[$key]))$out[$key]=$value[$key];
        foreach(['client_secret','service_account'] as $key)if(!empty($value[$key]))$out[$key]='********';
        $out['authorized']=!empty($value['refresh_token'])||!empty($value['service_account']);return $out;
    }
}
