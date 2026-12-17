<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class PrivateState {
    private $root; private $public;
    private static function normalized(string $path): string {
        $p=rtrim(str_replace('\\','/',$path),'/');return PHP_OS_FAMILY==='Windows'?strtolower($p):$p;
    }
    public static function plainDirectory(string $path,bool $create=false): string {
        if($path===''||strpos($path,"\0")!==false||preg_match('~(^|[/\\\\])\.{1,2}([/\\\\]|$)~',$path))throw new \RuntimeException('unsafe_storage_path');
        $parent=dirname($path);
        if(!is_dir($path)) {
            if(!$create)throw new \RuntimeException('storage_directory_missing');
            if($parent===$path)throw new \RuntimeException('unsafe_storage_path');
            self::plainDirectory($parent,true);
            if(!@mkdir($path,0700)&&!is_dir($path))throw new \RuntimeException('storage_not_writable');
        }
        $real=realpath($path);
        if($real===false||is_link($path)||self::normalized($real)!==self::normalized($path))throw new \RuntimeException('unsafe_storage_path');
        if($parent!==$path&&strlen($parent)>3)self::plainDirectory($parent,false);
        return rtrim(str_replace('\\','/',$real),'/');
    }
    public static function within(string $path,string $root): bool {
        $p=self::normalized($path);$r=self::normalized($root);return $p===$r||strpos($p,$r.'/')===0;
    }
    public function __construct(string $root,string $public) {
        $this->public=self::plainDirectory($public);
        if(self::within($root,$this->public))throw new \RuntimeException('private_storage_is_public');
        $this->root=self::plainDirectory($root,true);
        if(self::within($this->root,$this->public))throw new \RuntimeException('private_storage_is_public');
        @chmod($this->root,0700);
    }
    public function profilePath(string $id): string {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('invalid_profile_id');
        self::plainDirectory($this->root);$path=self::plainDirectory($this->root.'/'.$id,true);
        if(!self::within($path,$this->root))throw new \RuntimeException('unsafe_storage_path');@chmod($path,0700);return $path;
    }
    public function privateDirectory(string $directory): string {
        if(self::within($directory,$this->public))throw new \RuntimeException('private_storage_is_public');
        $path=self::plainDirectory($directory,true);
        if(self::within($path,$this->public))throw new \RuntimeException('private_storage_is_public');return $path;
    }
    private function statePath(string $id,string $name): string {
        if(!preg_match('/^[a-z][a-z0-9-]{0,60}\.json$/D',$name))throw new \InvalidArgumentException('invalid_state_name');
        $path=$this->profilePath($id).'/'.$name;self::plainFile($path);return $path;
    }
    public static function plainFile(string $file): void {
        self::plainDirectory(dirname($file));
        if(is_link($file)||(file_exists($file)&&!is_file($file)))throw new \RuntimeException('unsafe_storage_path');
        if(is_file($file)) {
            $stat=lstat($file);
            if(!$stat||($stat['nlink']??1)>1||self::normalized((string)realpath($file))!==self::normalized($file))throw new \RuntimeException('unsafe_storage_path');
        }
    }
    public function publicPath(array $profile): string {
        self::plainDirectory($this->public);$file=$this->public.'/'.Profile::filename($profile);self::plainFile($file);return $file;
    }
    public function lock(string $id) {
        $path=$this->profilePath($id).'/generation.lock';self::plainFile($path);
        $handle=@fopen($path,'c+b');if(!$handle)throw new \RuntimeException('lock_unavailable');@chmod($path,0600);
        if(!flock($handle,LOCK_EX|LOCK_NB)){fclose($handle);throw new \RuntimeException('profile_locked');}return $handle;
    }
    public function unlock($lock): void {if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
    public function readJson(string $id,string $name): ?array {
        $file=$this->statePath($id,$name);if(!is_file($file))return null;
        if(filesize($file)>4194304)throw new \RuntimeException('state_too_large');
        $data=file_get_contents($file);$value=json_decode($data,true);
        if(!is_array($value)||json_last_error()!==JSON_ERROR_NONE)throw new \RuntimeException('invalid_state');return $value;
    }
    public function writeJson(string $id,string $name,array $value): void {
        $file=$this->statePath($id,$name);$data=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if(strlen($data)>4194304)throw new \RuntimeException('state_too_large');
        $temp=$file.'.new.'.bin2hex(random_bytes(12));$handle=@fopen($temp,'xb');if(!$handle)throw new \RuntimeException('state_write_failed');@chmod($temp,0600);
        try {
            if(fwrite($handle,$data)!==strlen($data)||!fflush($handle))throw new \RuntimeException('state_write_failed');
            fclose($handle);$handle=null;self::plainFile($file);
            if(!@rename($temp,$file))throw new \RuntimeException('state_write_failed');
        }finally {if(is_resource($handle))fclose($handle);if(is_file($temp))@unlink($temp);}
    }
}
