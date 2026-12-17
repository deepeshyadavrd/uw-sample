<?php
declare(strict_types=1);
spl_autoload_register(function(string $class): void {
    $prefix='Brodlin\\GoogleFeed\\';
    if(strpos($class,$prefix)!==0)return;
    $relative=substr($class,strlen($prefix));
    if(!preg_match('/^[A-Za-z][A-Za-z0-9\\\\]*$/D',$relative))return;
    $file=__DIR__.'/'.str_replace('\\','/',$relative).'.php';if(is_file($file))require_once $file;
});
