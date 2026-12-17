<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;

final class AuthorizedHttp {
    private $http; private $token;
    public function __construct(Http $http,callable $token){$this->http=$http;$this->token=$token;}
    public function request(string $method,string $url,array $headers=[],?string $body=null): array {
        Http::allowedUrl($url);
        foreach($headers as $header)if(preg_match('/^authorization\s*:/i',$header))throw new \InvalidArgumentException('authorization_header_owned');
        for($attempt=0;$attempt<2;$attempt++) {
            $token=($this->token)($attempt===1);
            if(!is_string($token)||!preg_match('/^[A-Za-z0-9._~+\/-]+=*$/D',$token))throw new \RuntimeException('invalid_oauth_token');
            $r=$this->http->request($method,$url,array_merge($headers,['Authorization: Bearer '.$token]),$body);
            if($r['status']!==401)return $r;
        }
        throw new \RuntimeException('authorization_failed');
    }
}
