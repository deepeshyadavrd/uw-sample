<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Platform;
use Brodlin\GoogleFeed\Core\Profile;

/** Uses only a uniquely reversible native product alias; otherwise keeps the explicit route. */
final class Urls {
    private $family; private $base; private $store; private $language; private $locale; private $seo;
    public function __construct(int $family,string $base,int $store,int $language,string $locale,bool $seo) {
        if(!in_array($family,[2,3,4],true))throw new \InvalidArgumentException('unsupported_platform');
        if(!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8}){0,2}$/D',$locale))throw new \InvalidArgumentException('invalid_native_language');
        $this->family=$family;$this->base=Profile::baseUrl($base);$this->store=$store;
        $this->language=$language;$this->locale=$locale;$this->seo=$seo;
    }
    private function selected(array $r): bool {
        return $this->family===2||((int)($r['store_id']??-1)===$this->store
            &&(int)($r['language_id']??-1)===$this->language);
    }
    private function owns(array $r,int $id): bool {
        return $this->family===4?($r['key']??'')==='product_id'&&(string)($r['value']??'')===(string)$id
            :($r['query']??'')==='product_id='.$id;
    }
    private function keyword(string $s): bool {
        return $s!==''&&strlen($s)<=255&&preg_match('//u',$s)
            &&!preg_match('~[\x00-\x20\x7f/%?&#:\\\\]|^\.{1,2}$~u',$s);
    }
    public function product(int $id,array $rows): string {
        if($id<1)throw new \InvalidArgumentException('invalid_id');
        $query=['route'=>'product/product','product_id'=>$id];
        if($this->family===4)$query['language']=$this->locale;
        $fallback=$this->base.'index.php?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
        if(!$this->seo)return $fallback;
        $aliases=[];
        foreach($rows as $r)if($this->selected($r)&&$this->owns($r,$id))$aliases[]=(string)($r['keyword']??'');
        if(count($aliases)!==1||!$this->keyword($aliases[0]))return $fallback;
        $alias=$aliases[0];
        foreach($rows as $r) {
            $candidate=(string)($r['keyword']??'');
            if($candidate!==$alias&&($this->family!==4||substr($candidate,-strlen('/'.$alias))!=='/'.$alias))continue;
            // Both OC3 and OC4 decode without a language condition. OC4 also accepts suffix aliases.
            $scope=$this->family===2||(int)($r['store_id']??-1)===$this->store;
            if($scope&&!$this->owns($r,$id))return $fallback;
        }
        if($this->family!==4)return $this->base.rawurlencode($alias);
        unset($query['product_id']);
        return $this->base.rawurlencode($alias).'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    }
}
