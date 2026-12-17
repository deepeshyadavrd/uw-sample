<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\PrivateState;

final class OAuth {
    public const SCOPE='https://www.googleapis.com/auth/content';
    public const TOKEN='https://oauth2.googleapis.com/token';
    private $http; private $credentials; private $state;
    public function __construct(Http $http,Credentials $credentials,PrivateState $state){$this->http=$http;$this->credentials=$credentials;$this->state=$state;}
    public static function base64url(string $data): string {return rtrim(strtr(base64_encode($data),'+/','-_'),'=');}
    public function begin(string $id,string $binding): string {
        $lock=$this->state->lock($id);
        try {
            $value=$this->credentials->load($id);
            foreach(['client_id','client_secret','redirect_uri'] as $key)if(empty($value[$key]))throw new \RuntimeException('oauth_configuration_required');
            if($binding==='')throw new \InvalidArgumentException('oauth_binding_required');
            $state=self::base64url(random_bytes(32));$verifier=self::base64url(random_bytes(48));
            $this->state->writeJson($id,'oauth-state.json',['hash'=>hash('sha256',$state),'binding'=>hash('sha256',$binding),
                'expires_at'=>time()+600,'consumed'=>false,'client_id'=>$value['client_id'],'redirect_uri'=>$value['redirect_uri'],
                'secret'=>$this->credentials->seal($id,['verifier'=>$verifier,'binding'=>$binding])]);
            return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$value['client_id'],
                'redirect_uri'=>$value['redirect_uri'],'response_type'=>'code','scope'=>self::SCOPE,'access_type'=>'offline',
                'prompt'=>'consent','state'=>$state,'code_challenge'=>self::base64url(hash('sha256',$verifier,true)),'code_challenge_method'=>'S256'],'','&',PHP_QUERY_RFC3986);
        }finally {$this->state->unlock($lock);}
    }
    public function complete(string $id,string $state,string $binding,string $code): void {
        $lock=$this->state->lock($id);
        try {
            $pending=$this->state->readJson($id,'oauth-state.json');
            if(!$pending||!empty($pending['consumed']))throw new \RuntimeException('invalid_oauth_state');
            if(($pending['expires_at']??0)<time())throw new \RuntimeException('oauth_state_expired');
            if(!hash_equals((string)$pending['binding'],hash('sha256',$binding)))throw new \RuntimeException('oauth_binding_mismatch');
            if(!hash_equals((string)$pending['hash'],hash('sha256',$state)))throw new \RuntimeException('invalid_oauth_state');
            $value=$this->credentials->load($id);
            if(($value['client_id']??'')!==$pending['client_id']||($value['redirect_uri']??'')!==$pending['redirect_uri'])throw new \RuntimeException('oauth_configuration_changed');
            if($code===''||strlen($code)>4096||preg_match('/[\x00-\x20\x7f]/',$code))throw new \RuntimeException('invalid_oauth_code');
            $pending['consumed']=true;$this->state->writeJson($id,'oauth-state.json',$pending);
            $verifier=$this->credentials->open($id,$pending['secret'])['verifier'];
            $this->exchange($id,['client_id'=>$value['client_id'],'client_secret'=>$value['client_secret'],'redirect_uri'=>$value['redirect_uri'],
                'grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$verifier]);
        }finally {$this->state->unlock($lock);}
    }
    /** No shopper/admin session is assumed at the callback. Unpredictable state proves prior authorized setup. */
    public function completeCallback(string $id,string $state,string $code): void {
        $pending=$this->state->readJson($id,'oauth-state.json');
        if(!$pending||!empty($pending['consumed'])||!hash_equals((string)($pending['hash']??''),hash('sha256',$state)))throw new \RuntimeException('invalid_oauth_state');
        if(($pending['expires_at']??0)<time())throw new \RuntimeException('oauth_state_expired');
        $secret=$this->credentials->open($id,$pending['secret']);
        if(empty($secret['binding']))throw new \RuntimeException('oauth_binding_required');
        $this->complete($id,$state,$secret['binding'],$code);
    }
    private function exchange(string $id,array $form): string {
        $r=$this->http->request('POST',self::TOKEN,['Content-Type: application/x-www-form-urlencoded'],http_build_query($form,'','&',PHP_QUERY_RFC3986));
        if($r['status']!==200)throw new \RuntimeException('oauth_token_failed');$data=Http::json($r);
        if(!is_string($data['access_token']??null)||!preg_match('/^[A-Za-z0-9._~+\/-]+=*$/D',$data['access_token'])
            ||strtolower($data['token_type']??'')!=='bearer'||(int)($data['expires_in']??0)<60||(int)$data['expires_in']>86400)throw new \RuntimeException('invalid_oauth_token');
        $save=['access_token'=>$data['access_token'],'expires_at'=>time()+(int)$data['expires_in'],'token_kind'=>'oauth'];
        if(isset($data['refresh_token']))$save['refresh_token']=$data['refresh_token'];$this->credentials->save($id,$save);return $data['access_token'];
    }
    public function token(string $id,bool $force=false): string {
        $value=$this->credentials->load($id);
        if(!$force&&($value['token_kind']??'')==='oauth'&&!empty($value['access_token'])&&($value['expires_at']??0)>time()+60)return $value['access_token'];
        foreach(['client_id','client_secret','refresh_token'] as $key)if(empty($value[$key]))throw new \RuntimeException('oauth_authorization_required');
        return $this->exchange($id,['client_id'=>$value['client_id'],'client_secret'=>$value['client_secret'],
            'refresh_token'=>$value['refresh_token'],'grant_type'=>'refresh_token']);
    }
}
