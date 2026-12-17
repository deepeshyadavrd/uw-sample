<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\Profile;

final class Connection {
    private $http;
    public function __construct(AuthorizedHttp $http){$this->http=$http;}
    public function check(array $profile): array {
        $p=Profile::validate($profile);if($p['mode']!=='api')throw new \RuntimeException('api_mode_required');
        $account='accounts/'.$p['account_id'];$source=$account.'/dataSources/'.$p['data_source_id'];
        $headers=['x-goog-user-project: '.$p['project_id']];
        $a=$this->http->request('GET','https://merchantapi.googleapis.com/accounts/v1/'.$account,$headers);
        if($a['status']!==200)throw new \RuntimeException('merchant_account_unavailable');
        if((Http::json($a)['name']??'')!==$account)throw new \RuntimeException('merchant_account_mismatch');
        $s=$this->http->request('GET','https://merchantapi.googleapis.com/datasources/v1/'.$source,$headers);
        if($s['status']!==200)throw new \RuntimeException('merchant_source_unavailable');$data=Http::json($s);
        if(($data['name']??'')!==$source)throw new \RuntimeException('merchant_source_mismatch');
        if(($data['input']??'')!=='API'||!isset($data['primaryProductDataSource']))throw new \RuntimeException('api_data_source_required');
        $primary=$data['primaryProductDataSource'];
        if((!empty($primary['contentLanguage'])||!empty($primary['feedLabel']))
            &&(($primary['contentLanguage']??'')!==$p['content_language']||($primary['feedLabel']??'')!==$p['feed_label']))throw new \RuntimeException('merchant_source_context_mismatch');
        if(isset($primary['countries'])&&!in_array($p['country_code'],$primary['countries'],true))throw new \RuntimeException('merchant_source_country_mismatch');
        return ['connected'=>true,'account'=>$account,'source'=>$source,'input'=>'API','google_approved'=>false];
    }
}
