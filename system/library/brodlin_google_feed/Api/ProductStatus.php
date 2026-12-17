<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\Offer;

final class ProductStatus {
    private $http; private $ledger;
    public function __construct(AuthorizedHttp $http,Ledger $ledger){$this->http=$http;$this->ledger=$ledger;}
    public function read(array $profile,string $pageToken=''): array {
        $p=Profile::validate($profile);
        if(strlen($pageToken)>4096||preg_match('/[\x00-\x20\x7f]/',$pageToken))throw new \InvalidArgumentException('invalid_page_token');
        $query=['pageSize'=>100];if($pageToken!=='')$query['pageToken']=$pageToken;
        $url='https://merchantapi.googleapis.com/products/v1/accounts/'.$p['account_id'].'/products?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
        $response=$this->http->request('GET',$url,['x-goog-user-project: '.$p['project_id']]);
        if($response['status']!==200)throw new \RuntimeException('product_status_unavailable');$data=Http::json($response);
        $products=$data['products']??[];if(!is_array($products)||count($products)>100)throw new \RuntimeException('invalid_api_response');$out=[];
        foreach($products as $product) {
            $id=(string)($product['offerId']??'');if(!preg_match('/^[1-9][0-9]*$/D',$id))continue;
            if(($product['contentLanguage']??'')!==$p['content_language']||($product['feedLabel']??'')!==$p['feed_label']
                ||($product['dataSource']??'')!=='accounts/'.$p['account_id'].'/dataSources/'.$p['data_source_id'])continue;
            $record=$this->ledger->get($p,$id);if(!$record||($record['state']??'')!=='accepted')continue;
            $status=$product['productStatus']??[];$free='unknown';
            foreach($status['destinationStatuses']??[] as $destination) {
                if(($destination['reportingContext']??'')!=='FREE_LISTINGS')continue;
                if(in_array($p['country_code'],$destination['disapprovedCountries']??[],true))$free='disapproved';
                elseif(in_array($p['country_code'],$destination['pendingCountries']??[],true))$free='pending';
                elseif(in_array($p['country_code'],$destination['approvedCountries']??[],true))$free='approved';
            }
            $issues=[];foreach(array_slice($status['itemLevelIssues']??[],0,20) as $issue)$issues[]=[
                'code'=>Offer::text($issue['code']??'',100),'severity'=>Offer::text($issue['severity']??'',40),
                'description'=>Offer::text($issue['description']??'',240)];
            $out[]=['id'=>$id,'input'=>'accepted','processed'=>true,'free_listings'=>$free,'issues'=>$issues];
        }
        $next=$data['nextPageToken']??'';if(!is_string($next)||strlen($next)>4096)throw new \RuntimeException('invalid_api_response');
        return ['examined'=>count($products),'products'=>$out,'next_page_token'=>$next,'complete'=>$next==='','account_approval_verified'=>false];
    }
}
