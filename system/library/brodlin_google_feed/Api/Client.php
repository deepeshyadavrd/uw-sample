<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\PrivateState;
use Brodlin\GoogleFeed\Core\Profile;

final class Client {
    public static function authorized(PrivateState $state,string $keyDirectory,array $profile): AuthorizedHttp {
        $p=Profile::validate($profile);$http=new Http();$credentials=new Credentials($state,$keyDirectory);
        $provider=$p['auth_method']==='service_account'?new ServiceAccount($http,$credentials):new OAuth($http,$credentials,$state);
        return new AuthorizedHttp($http,function(bool $force)use($provider,$p): string {
            return $p['auth_method']==='service_account'?$provider->token($p['id'],$p['project_id'],$force):$provider->token($p['id'],$force);
        });
    }
}
