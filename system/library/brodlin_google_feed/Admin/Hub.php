<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Admin;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\PrivateState;
use Brodlin\GoogleFeed\Core\Reports;
use Brodlin\GoogleFeed\I18n\Messages;
use Brodlin\GoogleFeed\Api\Credentials;
use Brodlin\GoogleFeed\Api\Http;
use Brodlin\GoogleFeed\Api\OAuth;
use Brodlin\GoogleFeed\Api\ServiceAccount;
use Brodlin\GoogleFeed\Api\AuthorizedHttp;
use Brodlin\GoogleFeed\Api\Connection;
use Brodlin\GoogleFeed\Api\Ledger;
use Brodlin\GoogleFeed\Api\ProductStatus;

/** Native wrappers supply their framework controller; only this extension's settings are written. */
final class Hub {
    private $native; private $family; private $route; private $tokenName; private $locale='en-gb';
    public function __construct(object $native,int $family) {
        if(!in_array($family,[2,3,4],true))throw new \RuntimeException('unsupported_platform');
        $this->native=$native;$this->family=$family;$this->tokenName=$family===2?'token':'user_token';
        $this->route=$family===4?'extension/brodlin_google_feed/feed/brodlin_google_feed':'extension/feed/brodlin_google_feed';
    }
    public static function root(): string {
        if(!defined('DIR_IMAGE'))throw new \RuntimeException('native_configuration_missing');
        return PrivateState::plainDirectory(dirname(rtrim(DIR_IMAGE,'/\\')));
    }
    public static function stateDirectory(): string {
        $root=self::root();$identity=hash('sha256',$root.'|'.DB_DATABASE.'|'.DB_PREFIX);
        return dirname($root).'/.brodlin-google-feed-'.substr($identity,0,16);
    }
    private function state(): PrivateState {return new PrivateState(self::stateDirectory(),self::root());}
    private function link(array $extra=[]): string {
        $n=$this->native;$args=array_merge([$this->tokenName=>(string)($n->session->data[$this->tokenName]??''),'ui'=>$this->locale],$extra);
        return str_replace('&amp;','&',$n->url->link($this->route,http_build_query($args,'','&',PHP_QUERY_RFC3986),true));
    }
    private function profiles(): array {
        $raw=$this->native->config->get(Profile::CODE.'_profiles');return Profile::validateList(is_array($raw)?$raw:[]);
    }
    private function saveProfiles(array $profiles): void {
        $n=$this->native;$profiles=Profile::validateList($profiles);$status=0;
        foreach($profiles as $p)if($p['enabled'])$status=1;
        $values=[Profile::CODE.'_profiles'=>$profiles,Profile::CODE.'_status'=>$status];
        if($this->family===2)$values['brodlin_google_feed_status']=$status;
        $n->load->model('setting/setting');$n->model_setting_setting->editSetting(Profile::CODE,$values,0);
    }
    private function options(): array {
        $n=$this->native;$out=['store_id'=>[0=>(string)($n->config->get('config_name')?:'Default store')],'language_id'=>[],'currency'=>[]];
        foreach($n->db->query('SELECT store_id,name FROM `'.DB_PREFIX.'store` ORDER BY name')->rows as $r)$out['store_id'][(int)$r['store_id']]=$r['name'];
        foreach($n->db->query('SELECT language_id,name,code FROM `'.DB_PREFIX.'language` WHERE status=1 ORDER BY name')->rows as $r)$out['language_id'][(int)$r['language_id']]=$r['name'].' ('.$r['code'].')';
        foreach($n->db->query('SELECT code FROM `'.DB_PREFIX.'currency` WHERE status=1 ORDER BY code')->rows as $r)$out['currency'][$r['code']]=$r['code'];
        return $out;
    }
    private function defaultProfile(): array {
        $n=$this->native;$locale=(string)$n->config->get('config_language');$language=$n->db->query('SELECT language_id FROM `'.DB_PREFIX.'language` WHERE code=\''.$n->db->escape($locale)."' AND status=1")->row;
        $country=(int)$n->config->get('config_country_id');$countryRow=$n->db->query('SELECT iso_code_2 FROM `'.DB_PREFIX.'country` WHERE country_id='.$country)->row;
        return Profile::validate(['id'=>bin2hex(random_bytes(16)),'name'=>'Google Shopping','store_id'=>0,'language_id'=>(int)($language['language_id']??1),
            'content_language'=>substr($locale,0,2),'currency'=>(string)$n->config->get('config_currency'),'country_id'=>$country,
            'country_code'=>(string)($countryRow['iso_code_2']??''),'zone_id'=>(int)$n->config->get('config_zone_id'),
            'customer_group_id'=>(int)$n->config->get('config_customer_group_id'),'feed_label'=>(string)($countryRow['iso_code_2']??'')]);
    }
    public function index(): void {
        $n=$this->native;$error='';$m=Messages::language('en-gb');
        try {
            $requested=$n->request->get['ui']??'en-gb';if(!is_string($requested))throw new \RuntimeException('unsupported_interface_language');
            $m=Messages::language($requested);$this->locale=$requested;
            if(empty($n->session->data['brodlin_google_feed_csrf']))$n->session->data['brodlin_google_feed_csrf']=bin2hex(random_bytes(32));
            if(empty($n->session->data['brodlin_google_feed_binding']))$n->session->data['brodlin_google_feed_binding']=bin2hex(random_bytes(32));
            $method=$n->request->server['REQUEST_METHOD']??'GET';$modify=(bool)$n->user->hasPermission('modify',$this->route);
            Security::guard($method,(bool)$n->user->hasPermission('access',$this->route),$modify,
                (string)($n->session->data[$this->tokenName]??''),is_string($n->request->get[$this->tokenName]??null)?$n->request->get[$this->tokenName]:'',
                (string)$n->session->data['brodlin_google_feed_csrf'],is_string($n->request->post['csrf']??null)?$n->request->post['csrf']:'');
            $profiles=$this->profiles();$selected=$n->request->get['profile_id']??'';
            if(!is_string($selected))throw new \RuntimeException('invalid_profile_id');
            $p=null;foreach($profiles as $row)if($row['id']===$selected)$p=$row;
            if($p===null&&$selected!==''&&$selected!=='new')throw new \RuntimeException('unknown_profile');
            if($p===null&&$selected==='')$p=$profiles[0]??null;
            $new=$p===null;if($p===null)$p=$this->defaultProfile();
            $state=$this->state();
            if($method==='GET'&&($n->request->get['action']??'')==='diagnostics') {
                $file=$state->profilePath($p['id']).'/diagnostics.csv';PrivateState::plainFile($file);
                if(!is_file($file))throw new \RuntimeException('diagnostics_not_available');
                $n->response->addHeader('Content-Type: text/csv; charset=UTF-8');$n->response->addHeader('Cache-Control: no-store');
                $n->response->addHeader('Content-Disposition: attachment; filename="brodlin-google-feed-diagnostics.csv"');
                $n->response->setOutput(file_get_contents($file));return;
            }
            if($method==='POST') {
                try {
                    $action=$n->request->post['action']??'';
                    if(!is_string($action))throw new \RuntimeException('invalid_admin_action');
                    if($action==='save') {
                        $input=$n->request->post['profile']??null;if(!is_array($input))throw new \RuntimeException('invalid_profile');
                        if(!$new&&($input['id']??'')!==$p['id'])throw new \RuntimeException('invalid_profile_id');
                        $raw=array_replace($p,$input);$raw['enabled']=$input['enabled']??0;
                        if(isset($raw['category_map_json'])) {
                            if(!is_string($raw['category_map_json']))throw new \RuntimeException('invalid_category_map');
                            $map=json_decode($raw['category_map_json'],true);
                            if(!is_array($map)||json_last_error()!==JSON_ERROR_NONE)throw new \RuntimeException('invalid_category_map');
                            $raw['category_map']=$map;unset($raw['category_map_json']);
                        }
                        $saved=Profile::validate($raw);$updated=[];$found=false;
                        foreach($profiles as $row){if($row['id']===$saved['id']){$updated[]=$saved;$found=true;}else $updated[]=$row;}
                        if(!$found)$updated[]=$saved;Profile::validateList($updated);
                        $credentials=$n->request->post['credentials']??[];
                        if(!is_array($credentials)||array_diff(array_keys($credentials),['client_id','client_secret','redirect_uri','service_account']))throw new \RuntimeException('unknown_credential_field');
                        $credentials=array_filter($credentials,function($value){return $value!==''&&$value!=='********';});
                        $lock=$state->lock($saved['id']);
                        try {
                            if($credentials)(new Credentials($state,self::stateDirectory().'/key'))->save($saved['id'],$credentials);
                            $this->saveProfiles($updated);
                        }finally {$state->unlock($lock);}
                        $p=$saved;$message='saved';
                    }elseif($action==='remove_profile') {
                        if($new)throw new \RuntimeException('unknown_profile');
                        $this->saveProfiles(array_values(array_filter($profiles,function($row)use($p){return $row['id']!==$p['id'];})));$message='removed';
                    }else {
                        if($new)throw new \RuntimeException('unknown_profile');
                        $credentials=new Credentials($state,self::stateDirectory().'/key');$http=new Http();$oauth=new OAuth($http,$credentials,$state);
                        if($action==='authorize') {
                            $url=$oauth->begin($p['id'],(string)$n->session->data['brodlin_google_feed_binding']);$n->response->redirect($url);return;
                        }
                        $lock=$state->lock($p['id']);
                        try {
                            if($action==='disconnect'){$credentials->disconnect($p['id']);$message='disconnected';}
                            elseif($action==='confirm_target') {
                                $preview=$state->readJson($p['id'],'api-preview.json');$hash=$n->request->post['target_hash']??'';
                                if(!$preview||!is_string($hash)||!hash_equals((string)$preview['target_hash'],$hash))throw new \RuntimeException('target_preview_changed');
                                (new Ledger($state))->approve($p,$hash);$message='target_confirmed';
                            }elseif(in_array($action,['check_connection','refresh_product_status','next_product_status'],true)) {
                                $provider=$p['auth_method']==='service_account'?new ServiceAccount($http,$credentials):$oauth;
                                $authorized=new AuthorizedHttp($http,function(bool $force)use($provider,$p){return $p['auth_method']==='service_account'?
                                    $provider->token($p['id'],$p['project_id'],$force):$provider->token($p['id'],$force);});
                                if($action==='check_connection'){(new Connection($authorized))->check($p);$message='connected';}
                                else {
                                    $ledger=new Ledger($state);$pageToken='';
                                    if($action==='next_product_status') {
                                        $previous=$state->readJson($p['id'],'product-status.json');
                                        if(!$previous||($previous['target_hash']??'')!==$ledger->preview($p)['target_hash']||empty($previous['next_page_token']))throw new \RuntimeException('product_status_page_unavailable');
                                        $pageToken=$previous['next_page_token'];
                                    }
                                    $processed=(new ProductStatus($authorized,$ledger))->read($p,$pageToken);$processed['target_hash']=$ledger->preview($p)['target_hash'];
                                    $state->writeJson($p['id'],'product-status.json',$processed);$message='status_saved';}
                            }else throw new \RuntimeException('invalid_admin_action');
                        }finally {$state->unlock($lock);}
                    }
                    $n->session->data['brodlin_google_feed_success']=$message;
                    $n->response->redirect($this->link(['profile_id'=>$action==='remove_profile'?'new':$p['id']]));return;
                }catch(\Throwable $failure){$error=$failure->getMessage();}
            }
            $vm=['messages'=>$m,'locale'=>$this->locale,'profile'=>$p,'action'=>$this->link(['profile_id'=>$new?'new':$p['id']]),
                'csrf'=>$n->session->data['brodlin_google_feed_csrf'],'modify'=>$modify,'new'=>$new,'links'=>[],'languages'=>[],
                'options'=>$this->options(),'secrets'=>[],'result'=>[],'error'=>$error,'success'=>$n->session->data['brodlin_google_feed_success']??'',
                'csv_url'=>'','public_url'=>'','commands'=>[],'target'=>null,'processed'=>[]];unset($n->session->data['brodlin_google_feed_success']);
            foreach($profiles as $row)$vm['links'][]=['url'=>$this->link(['profile_id'=>$row['id']]),'name'=>$row['name'],'active'=>$row['id']===$p['id']];
            $vm['links'][]=['url'=>$this->link(['profile_id'=>'new']),'name'=>$m['new_profile'],'active'=>$new];
            foreach(['en-gb'=>'English','he-il'=>'עברית','fr-fr'=>'Français','es-es'=>'Español','de-de'=>'Deutsch'] as $locale=>$name)
                $vm['languages'][]=['url'=>str_replace('&amp;','&',$n->url->link($this->route,http_build_query([$this->tokenName=>$n->session->data[$this->tokenName],
                    'ui'=>$locale,'profile_id'=>$new?'new':$p['id']],'','&',PHP_QUERY_RFC3986),true)),'name'=>$name,'locale'=>$locale];
            if($p['mode']==='api') {
                $vm['secrets']=(new Credentials($state,self::stateDirectory().'/key'))->masked($p['id']);
                $vm['result']=$state->readJson($p['id'],'last-sync.json')??[];$vm['target']=$state->readJson($p['id'],'api-preview.json');
                $vm['processed']=$state->readJson($p['id'],'product-status.json')??[];
                $currentTarget=(new Ledger($state))->preview($p)['target_hash'];
                if(($vm['processed']['target_hash']??'')!==$currentTarget)$vm['processed']=[];
                if($vm['target']&&($vm['target']['target_hash']??'')!==$currentTarget)$vm['target']=null;
            }else $vm['result']=$state->readJson($p['id'],'last-run.json')??[];
            if(is_file($state->profilePath($p['id']).'/diagnostics.csv'))$vm['csv_url']=$this->link(['profile_id'=>$p['id'],'action'=>'diagnostics']);
            $base=defined('HTTPS_CATALOG')?HTTPS_CATALOG:(defined('HTTP_CATALOG')?HTTP_CATALOG:(defined('HTTPS_SERVER')?HTTPS_SERVER:HTTP_SERVER));
            if($p['store_id']!==0) {$store=$n->db->query('SELECT * FROM `'.DB_PREFIX.'store` WHERE store_id='.$p['store_id'])->row;$base=($store['ssl']??'')?:($store['url']??$base);}
            $vm['public_url']=rtrim($base,'/').'/'.Profile::filename($p);
            $baseCommand='php '.escapeshellarg(dirname(__DIR__).'/cli.php').' --root='.escapeshellarg(self::root()).
                ' --private='.escapeshellarg(self::stateDirectory()).' --profile='.$p['id'];
            $vm['commands']['dry_run']=$baseCommand.' --dry-run';$vm['commands'][$p['mode']==='api'?'sync':'publish']=$baseCommand.($p['mode']==='api'?' --sync':' --publish');
            $n->document->setTitle($m['title']);$data=['module_html'=>View::render($vm)];
            foreach(['header','column_left','footer'] as $part)$data[$part]=$n->load->controller('common/'.$part);
            $view=$this->family===4?'extension/brodlin_google_feed/feed/brodlin_google_feed':'extension/feed/brodlin_google_feed';
            $n->response->addHeader('Cache-Control: no-store');$n->response->setOutput($n->load->view($view,$data));
        }catch(\Throwable $failure) {
            $n->response->addHeader('HTTP/1.1 403 Forbidden');$n->response->addHeader('Content-Type: text/plain; charset=UTF-8');
            $n->response->setOutput(Messages::error($m,$failure->getMessage()));
        }
    }
    public function install(): void {
        $n=$this->native;
        $parent=$this->family===4?'extension/feed':'extension/extension/feed';
        if(!$n->user->hasPermission('modify',$this->route)&&!$n->user->hasPermission('modify',$parent))throw new \RuntimeException('permission_denied');
        if($n->config->get(Profile::CODE.'_profiles')===null)$this->saveProfiles([]);
    }
    public function uninstall(): void {
        // Stop future work; native uninstall owns registration. Preserve XML, encrypted state and Google inventory.
        if(!$this->native->user->hasPermission('modify',$this->route))throw new \RuntimeException('permission_denied');
        $profiles=$this->profiles();foreach($profiles as &$profile)$profile['enabled']=0;unset($profile);$this->saveProfiles($profiles);
    }
}
