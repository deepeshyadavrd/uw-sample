<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Admin;

final class Security {
    public static function guard(string $method,bool $access,bool $modify,string $expectedToken,string $token,string $expectedCsrf,string $csrf): void {
        if(!in_array($method,['GET','POST'],true))throw new \RuntimeException('invalid_admin_method');
        if(!$access||($method==='POST'&&!$modify))throw new \RuntimeException('permission_denied');
        if($expectedToken===''||!hash_equals($expectedToken,$token))throw new \RuntimeException('native_token_invalid');
        if($method==='POST'&&($expectedCsrf===''||!hash_equals($expectedCsrf,$csrf)))throw new \RuntimeException('csrf_invalid');
    }
}
