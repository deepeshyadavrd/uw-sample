<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\PrivateState;

final class Ledger {
    private $state;
    public function __construct(PrivateState $state){$this->state=$state;}
    public function preview(array $profile): array {
        $p=Profile::validate($profile);$identity=array_intersect_key($p,array_flip(['id','store_id','language_id','content_language','currency',
            'country_id','zone_id','customer_group_id','account_id','data_source_id','feed_label']));
        return ['identity'=>$identity,'target_hash'=>hash('sha256',json_encode($identity,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))];
    }
    public function approve(array $profile,string $expectedHash): void {
        $p=Profile::validate($profile);$preview=$this->preview($p);
        if(!hash_equals($preview['target_hash'],$expectedHash))throw new \RuntimeException('target_preview_changed');
        $this->state->writeJson($p['id'],'api-target.json',$preview+['approved_at'=>time()]);
    }
    public function requireApproval(array $profile): void {
        $p=Profile::validate($profile);$approval=$this->state->readJson($p['id'],'api-target.json');$current=$this->preview($p);
        if(!$approval||!hash_equals($current['target_hash'],(string)($approval['target_hash']??'')))throw new \RuntimeException('target_confirmation_required');
    }
    private function key(array $p,string $id): string {
        if(!preg_match('/^[1-9][0-9]*$/D',$id))throw new \InvalidArgumentException('invalid_offer_id');return hash('sha256',$this->preview($p)['target_hash'].'/'.$id);
    }
    public function get(array $profile,string $id): ?array {
        $p=Profile::validate($profile);$key=$this->key($p,$id);$shard=$this->state->readJson($p['id'],'api-ledger-'.substr($key,0,2).'.json')??[];
        return $shard[$key]??null;
    }
    public function put(array $profile,string $id,array $record): void {
        $p=Profile::validate($profile);$key=$this->key($p,$id);$name='api-ledger-'.substr($key,0,2).'.json';
        $shard=$this->state->readJson($p['id'],$name)??[];
        $record['offer_id']=$id;$record['target_hash']=$this->preview($p)['target_hash'];$shard[$key]=$record;
        $this->state->writeJson($p['id'],$name,$shard);
    }
    public function remove(array $profile,string $id): void {throw new \RuntimeException('product_removal_disabled');}
}
