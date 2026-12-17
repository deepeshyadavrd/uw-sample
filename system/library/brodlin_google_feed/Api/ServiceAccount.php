<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;

final class ServiceAccount {
    private $http; private $credentials;
    public function __construct(Http $http,Credentials $credentials){$this->http=$http;$this->credentials=$credentials;}
    public function token(string $id,string $project,bool $force=false): string {
        $saved=$this->credentials->load($id);$sa=json_decode($saved['service_account']??'',true);
        if(!is_array($sa)||($sa['type']??'')!=='service_account'||($sa['token_uri']??'')!==OAuth::TOKEN
            ||!is_string($sa['private_key']??null)||!is_string($sa['client_email']??null)
            ||!preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/D',(string)($sa['project_id']??'')))throw new \RuntimeException('invalid_service_account');
        if($sa['project_id']!==$project)throw new \RuntimeException('service_account_project_mismatch');
        if(!preg_match('/^[a-zA-Z0-9._-]+@'.preg_quote($project,'/').'\.iam\.gserviceaccount\.com$/D',$sa['client_email']))throw new \RuntimeException('invalid_service_account');
        if(!$force&&($saved['token_kind']??'')==='service_account'&&($saved['token_project']??'')===$project
            &&!empty($saved['access_token'])&&($saved['expires_at']??0)>time()+60)return $saved['access_token'];
        $key=openssl_pkey_get_private($sa['private_key']);if($key===false)throw new \RuntimeException('invalid_service_account_key');
        $details=openssl_pkey_get_details($key);
        if(!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<2048)throw new \RuntimeException('invalid_service_account_key');
        $now=time();$header=['alg'=>'RS256','typ'=>'JWT'];
        if(!empty($sa['private_key_id']))$header['kid']=$sa['private_key_id'];
        $claims=['iss'=>$sa['client_email'],'scope'=>OAuth::SCOPE,'aud'=>OAuth::TOKEN,'iat'=>$now,'exp'=>$now+3600];
        $jwt=OAuth::base64url(json_encode($header,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)).'.'.
            OAuth::base64url(json_encode($claims,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));$signature='';
        if(!openssl_sign($jwt,$signature,$key,OPENSSL_ALGO_SHA256))throw new \RuntimeException('service_account_sign_failed');
        $r=$this->http->request('POST',OAuth::TOKEN,['Content-Type: application/x-www-form-urlencoded'],http_build_query([
            'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.OAuth::base64url($signature)],'','&',PHP_QUERY_RFC3986));
        if($r['status']!==200)throw new \RuntimeException('service_account_token_failed');$data=Http::json($r);
        if(!is_string($data['access_token']??null)||!preg_match('/^[A-Za-z0-9._~+\/-]+=*$/D',$data['access_token'])
            ||strtolower($data['token_type']??'')!=='bearer'||(int)($data['expires_in']??0)<60||(int)$data['expires_in']>86400)throw new \RuntimeException('invalid_oauth_token');
        $this->credentials->save($id,['access_token'=>$data['access_token'],'expires_at'=>$now+(int)$data['expires_in'],
            'token_kind'=>'service_account','token_project'=>$project]);return $data['access_token'];
    }
}
