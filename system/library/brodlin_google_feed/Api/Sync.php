<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\PrivateState;
use Brodlin\GoogleFeed\Core\Reports;

/** Full local validation precedes per-offer writes. API publication is deliberately not called atomic. */
final class Sync {
    private $state; private $http; private $ledger;
    public function __construct(PrivateState $state,AuthorizedHttp $http){$this->state=$state;$this->http=$http;$this->ledger=new Ledger($state);}
    private function candidate(iterable $entries,array $p): array {
        $target=$this->ledger->preview($p)['target_hash'];$dir=$this->state->profilePath($p['id']);
        $temp=$dir.'/api-candidate.new.'.bin2hex(random_bytes(12));$h=@fopen($temp,'xb');if(!$h)throw new \RuntimeException('candidate_write_failed');@chmod($temp,0600);
        $diagnosticFile=$dir.'/diagnostics.csv';PrivateState::plainFile($diagnosticFile);
        $diagnosticTemp=$diagnosticFile.'.new.'.bin2hex(random_bytes(12));$diagnostic=@fopen($diagnosticTemp,'xb');
        if(!$diagnostic){fclose($h);@unlink($temp);throw new \RuntimeException('report_write_failed');}@chmod($diagnosticTemp,0600);Reports::header($diagnostic);
        $seen=0;$included=0;$excluded=0;$ids=[];$committed=false;
        try {
            foreach($entries as $entry) {
                if(!is_array($entry)||!array_key_exists('offer',$entry))throw new \RuntimeException('invalid_catalog_entry');$seen++;
                Reports::entry($diagnostic,$entry);
                if($entry['offer']===null){$excluded++;continue;}
                $payload=ProductMapper::map($entry['offer'],$p);$id=$payload['offerId'];
                if(isset($ids[$id]))throw new \RuntimeException('duplicate_offer_id');$ids[$id]=true;
                $body=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $line=json_encode(['id'=>$id,'hash'=>hash('sha256',$body),'body'=>$body],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
                if(strlen($line)>262144||fwrite($h,$line)!==strlen($line))throw new \RuntimeException('candidate_write_failed');$included++;
            }
            if(!$seen||!$included)throw new \RuntimeException('empty_catalog');
            if($excluded*100>$seen*$p['max_excluded'])throw new \RuntimeException('excluded_ratio_guard');
            $previous=$this->state->readJson($p['id'],'api-catalog.json');
            if($previous&&($previous['target_hash']??'')===$target&&$included*100<(int)$previous['included']*(100-$p['max_drop']))throw new \RuntimeException('catalog_drop_guard');
            if(!fflush($h))throw new \RuntimeException('candidate_write_failed');fclose($h);$h=null;
            $file=$dir.'/api-candidate.ndjson';PrivateState::plainFile($file);if(!@rename($temp,$file))throw new \RuntimeException('candidate_write_failed');$committed=true;
            if(!fflush($diagnostic))throw new \RuntimeException('report_write_failed');fclose($diagnostic);$diagnostic=null;
            PrivateState::plainFile($diagnosticFile);if(!@rename($diagnosticTemp,$diagnosticFile))throw new \RuntimeException('report_write_failed');
            return ['file'=>$file,'seen'=>$seen,'included'=>$included,'excluded'=>$excluded,'target_hash'=>$target,'sha256'=>hash_file('sha256',$file)];
        }finally {if(is_resource($h))fclose($h);if(!$committed&&is_file($temp))@unlink($temp);
            if(is_resource($diagnostic))fclose($diagnostic);if(is_file($diagnosticTemp))@unlink($diagnosticTemp);}
    }
    public function preview(iterable $entries,array $profile): array {
        $p=Profile::validate($profile);$lock=$this->state->lock($p['id']);
        try {$candidate=$this->candidate($entries,$p);unset($candidate['file']);$preview=$this->ledger->preview($p)+$candidate;
            $this->state->writeJson($p['id'],'api-preview.json',$preview);return $preview;}
        finally {$this->state->unlock($lock);}
    }
    public function run(iterable $entries,array $profile,int $limit): array {
        $p=Profile::validate($profile);
        if(!$p['enabled'])throw new \RuntimeException('profile_disabled');if($p['mode']!=='api')throw new \RuntimeException('api_mode_required');
        if($limit<1||$limit>100)throw new \InvalidArgumentException('invalid_api_limit');$limit=min($limit,$p['api_batch']);
        $lock=$this->state->lock($p['id']);$handle=null;
        try {
            $candidate=$this->candidate($entries,$p);$this->ledger->requireApproval($p);(new Connection($this->http))->check($p);
            // Preserve the previous full validated count even if no product is accepted in this worker run.
            $this->state->writeJson($p['id'],'api-catalog.json',array_diff_key($candidate,['file'=>true]));
            $r=['profile_id'=>$p['id'],'mode'=>'api','seen'=>$candidate['seen'],'included'=>$candidate['included'],'excluded'=>$candidate['excluded'],
                'accepted'=>0,'rejected'=>0,'pending'=>0,'unchanged'=>0,'attempted'=>0,'atomic'=>false,'google_approved'=>false];
            $handle=fopen($candidate['file'],'rb');if(!$handle)throw new \RuntimeException('candidate_read_failed');$stop=false;
            try {
            while(($line=fgets($handle,262145))!==false) {
                $item=json_decode($line,true);if(!is_array($item)||!isset($item['id'],$item['body'],$item['hash']))throw new \RuntimeException('candidate_corrupted');
                $id=(string)$item['id'];$previous=$this->ledger->get($p,$id);$same=$previous&&($previous['hash']??'')===$item['hash'];
                if($same&&($previous['state']??'')==='accepted'&&($previous['accepted_at']??0)>time()-7*86400){$r['unchanged']++;continue;}
                if($same&&($previous['state']??'')==='rejected'){$r['rejected']++;continue;}
                if($stop||$r['attempted']>=$limit||($same&&($previous['next_at']??0)>time())){$r['pending']++;continue;}
                $r['attempted']++;$record=['hash'=>$item['hash'],'attempts'=>$same?(int)($previous['attempts']??0)+1:1,'last_at'=>time()];
                $source='accounts/'.$p['account_id'].'/dataSources/'.$p['data_source_id'];
                $url='https://merchantapi.googleapis.com/products/v1/accounts/'.$p['account_id'].'/productInputs:insert?dataSource='.rawurlencode($source);
                try {$response=$this->http->request('POST',$url,['Content-Type: application/json','x-goog-user-project: '.$p['project_id']],$item['body']);}
                catch(\Throwable $error) {
                    $code=$error->getMessage();
                    if($code==='authorization_failed'){$r['error']=$code;$stop=true;$r['pending']++;continue;}
                    if($code!=='api_network_failure')throw $error;
                    $response=['status'=>503,'headers'=>[],'body'=>'{}'];
                }
                $status=(int)$response['status'];$record['http_status']=$status;
                if($status===200) {
                    $data=Http::json($response);$expected='accounts/'.$p['account_id'].'/productInputs/'.$p['content_language'].'~'.$p['feed_label'].'~'.$id;
                    if(($data['name']??'')!==$expected)throw new \RuntimeException('unexpected_product_input_identity');
                    $record+=['state'=>'accepted','accepted_at'=>time(),'name'=>$data['name']];$r['accepted']++;
                }elseif($status===429||$status>=500) {
                    if($record['attempts']>=8){$record['state']='rejected';$record['error']='retry_exhausted';$r['rejected']++;}
                    else {
                        $retry=(string)($response['headers']['retry-after']??'');$delay=ctype_digit($retry)?min(3600,max(30,(int)$retry)):min(3600,30*(2**min(7,$record['attempts']-1)));
                        $record+=['state'=>'retry','next_at'=>time()+$delay];$r['pending']++;
                    }
                    $stop=true;
                }elseif(in_array($status,[401,403,404],true)) {
                    $r['error']=$status===403?'merchant_permission_denied':'merchant_target_unavailable';$r['pending']++;$stop=true;continue;
                }else {$record+=['state'=>'rejected','error'=>'product_input_rejected'];$r['rejected']++;}
                try {$this->ledger->put($p,$id,$record);}
                catch(\Throwable $error) {$r['checkpoint_saved']=false;throw new \RuntimeException('api_checkpoint_failed');}
            }
            if(!feof($handle))throw new \RuntimeException('candidate_read_failed');
            }catch(\Throwable $error) {
                // Prior accepted writes remain real even if a later response/checkpoint fails.
                $code=$error->getMessage();$r['error']=preg_match('/^[a-z][a-z0-9_]{0,79}$/D',$code)?$code:'operation_failed';
                $r['pending']=max($r['pending'],$r['included']-$r['accepted']-$r['rejected']-$r['unchanged']);
            }
            $r['finished_at']=gmdate('c');$r['report_saved']=true;
            try {$this->state->writeJson($p['id'],'last-sync.json',$r);}
            catch(\Throwable $error) {$r['report_saved']=false;$r['warning']='report_write_failed';}
            return $r;
        }finally {if(is_resource($handle))fclose($handle);$this->state->unlock($lock);}
    }
}
