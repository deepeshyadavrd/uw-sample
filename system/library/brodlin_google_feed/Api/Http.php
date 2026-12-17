<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;

class Http {
    public static function allowedUrl(string $url): void {
        $u=parse_url($url);$path=$u['path']??'';
        if(!$u||($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port'])||isset($u['fragment'])
            ||preg_match('/[\x00-\x20\x7f\\\\]/',$url)||preg_match('~(^|/)\.{1,2}(/|$)~',rawurldecode($path)))throw new \InvalidArgumentException('untrusted_api_endpoint');
        if(($u['host']??'')==='oauth2.googleapis.com'&&$path==='/token'&&!isset($u['query']))return;
        if(($u['host']??'')==='merchantapi.googleapis.com'&&preg_match('~^/(?:accounts|datasources|products)/v1/accounts/[1-9][0-9]*(?:/[^?#]*)?$~D',$path))return;
        throw new \InvalidArgumentException('untrusted_api_endpoint');
    }
    public function request(string $method,string $url,array $headers=[],?string $body=null): array {
        self::allowedUrl($url);
        if(!in_array($method,['GET','POST','PATCH','DELETE'],true)||($method==='GET'&&$body!==null))throw new \InvalidArgumentException('invalid_http_method');
        if(!extension_loaded('curl'))throw new \RuntimeException('curl_required');
        foreach($headers as $header)if(!is_string($header)||preg_match('/[\r\n\x00]/',$header))throw new \InvalidArgumentException('invalid_http_header');
        $curl=curl_init($url);$output='';$responseHeaders=[];$large=false;
        curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>false,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>40,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_USERAGENT=>'Brodlin-Google-Shopping-Feed/1.0.0',
            CURLOPT_WRITEFUNCTION=>function($c,string $chunk)use(&$output,&$large): int {
                if(strlen($output)+strlen($chunk)>2097152){$large=true;return 0;}$output.=$chunk;return strlen($chunk);},
            CURLOPT_HEADERFUNCTION=>function($c,string $line)use(&$responseHeaders): int {
                $parts=explode(':',$line,2);if(count($parts)===2)$responseHeaders[strtolower(trim($parts[0]))]=trim($parts[1]);return strlen($line);}]);
        if($body!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,$body);
        try {
            $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            if($large)throw new \RuntimeException('api_response_too_large');
            if($ok===false)throw new \RuntimeException('api_network_failure');
            if($status>=300&&$status<400)throw new \RuntimeException('api_redirect_rejected');
            return ['status'=>$status,'headers'=>$responseHeaders,'body'=>$output];
        }finally {curl_close($curl);}
    }
    public static function json(array $response): array {
        $value=json_decode($response['body']??'',true);
        if(!is_array($value)||json_last_error()!==JSON_ERROR_NONE)throw new \RuntimeException('invalid_api_response');return $value;
    }
}
