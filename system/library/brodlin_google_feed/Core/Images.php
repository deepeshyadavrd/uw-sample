<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class Images {
    private string $directory;
    private string $base;
    public function __construct(string $directory,string $base) {
        $real=realpath($directory);
        if($real===false||!is_dir($real))throw new \InvalidArgumentException('invalid_image_directory');
        $this->directory=rtrim(str_replace('\\','/',$real),'/').'/';
        $this->base=Profile::baseUrl($base);
    }
    public function inspect(string $relative): ?array {
        if($relative===''||$relative[0]==='/'||preg_match('~[\\\\\x00-\x1f]|(^|/)\.{1,2}(/|$)|(^|/)cache(/|$)~i',$relative)
            ||preg_match('/^[a-z]:|%(?:2e|2f|5c|00)/i',$relative)
            ||preg_match('/^(?:no[_-]?image|placeholder)\./i',basename($relative)))return null;
        $file=$this->directory.$relative;$real=realpath($file);
        if($real===false||!is_file($real)||!is_readable($real)||is_link($file))return null;
        $normal=str_replace('\\','/',$real);
        $inside=PHP_OS_FAMILY==='Windows'?strncasecmp($normal,$this->directory,strlen($this->directory))===0
            :strpos($normal,$this->directory)===0;
        if(!$inside)return null;
        $size=filesize($real);
        if($size===false||$size<=0||$size>16777216)return null;
        $info=@getimagesize($real);if(!$info||$info[0]<=0||$info[1]<=0||$info[0]*$info[1]>64000000)return null;
        $allowed=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp',
            'bmp'=>'image/bmp','tif'=>'image/tiff','tiff'=>'image/tiff'];
        $extension=strtolower(pathinfo($relative,PATHINFO_EXTENSION));
        if(!isset($allowed[$extension])||($info['mime']??'')!==$allowed[$extension])return null;
        return ['url'=>$this->base.implode('/',array_map('rawurlencode',explode('/',$relative))),
            'width'=>(int)$info[0],'height'=>(int)$info[1],'bytes'=>(int)$size];
    }
    public static function minimum(array $context): int {
        $min=max(100,(int)($context['min_image']??500));
        if(new \DateTimeImmutable((string)$context['now'])>=new \DateTimeImmutable('2027-01-31T00:00:00Z'))$min=max(500,$min);
        return $min;
    }
}
