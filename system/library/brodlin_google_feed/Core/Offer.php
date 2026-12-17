<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class Offer {
    private static function fail(string $code): array {return ['offer'=>null,'reasons'=>[$code],'warnings'=>[]];}
    public static function text($value,int $limit): string {
        if(!is_scalar($value)&&$value!==null)throw new \InvalidArgumentException('invalid_text');
        $s=(string)$value;
        if(!preg_match('//u',$s))throw new \InvalidArgumentException('invalid_text');
        $s=html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $s=preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is','',$s);
        $s=preg_replace('~</?(?:p|div|br|li|h[1-6])\b[^>]*>~i',' ',$s);$s=strip_tags($s);
        $s=str_replace("\u{2014}",' - ',$s);
        $s=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$s);
        $s=trim(preg_replace('/\s+/u',' ',$s));
        if(!preg_match('/^.{0,'.$limit.'}/us',$s,$m))throw new \InvalidArgumentException('invalid_text');
        return $m[0];
    }
    public static function gtin($value): ?string {
        if(!is_scalar($value)&&$value!==null)return null;
        $s=preg_replace('/[ -]/','',trim((string)$value));
        if(!preg_match('/^(?:[0-9]{8}|[0-9]{12}|[0-9]{13}|[0-9]{14})$/D',$s)||preg_match('/^0+$/D',$s))return null;
        $sum=0;$weight=3;
        for($i=strlen($s)-2;$i>=0;$i--){$sum+=(int)$s[$i]*$weight;$weight=4-$weight;}
        if((10-$sum%10)%10%10!==(int)$s[strlen($s)-1])return null;
        $prefix=strlen($s)===8?$s:substr(str_pad($s,14,'0',STR_PAD_LEFT),1);
        if(preg_match('/^(?:02|04|2|05|98|99)/D',$prefix))return null;
        return $s;
    }
    public static function identity(string $gtin): string {return str_pad($gtin,14,'0',STR_PAD_LEFT);}
    public static function safeUrl(string $url,string $base): bool {
        $url=html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8');
        if(strlen($url)>2000||preg_match('/[^\x21-\x7e]/',$url))return false;
        try {$u=parse_url($url);$b=parse_url(Profile::baseUrl($base));}catch(\Throwable $e){return false;}
        if(!$u||($u['scheme']??'')!=='https'||strtolower($u['host']??'')!==strtolower($b['host'])
            ||($u['port']??443)!==($b['port']??443)||isset($u['user'])||isset($u['pass'])||isset($u['fragment']))return false;
        $path=rawurldecode($u['path']??'/');$root=rawurldecode($b['path']??'/');
        return strpos($path,$root)===0&&!preg_match('~(^|/)\.{1,2}(/|$)|[\\\\\x00-\x20\x7f]~',$path)
            &&!preg_match('/%25(?:2e|2f|5c|00)/i',$u['path']??'');
    }
    public static function normalize(array $row,array $context,array $shared): array {
        $id=(string)($row['product_id']??'');if(!preg_match('/^[1-9][0-9]*$/D',$id))return self::fail('invalid_id');
        if((int)($row['minimum']??1)>1)return self::fail('minimum_quantity_review');
        if(!empty($row['required_options']))return self::fail('required_options_review');
        if(!empty($row['master_id']))return self::fail('native_variant_review');
        $link=html_entity_decode((string)($row['link']??''),ENT_QUOTES|ENT_HTML5,'UTF-8');
        if(empty($row['route_safe'])||!self::safeUrl($link,$context['base_url']))return self::fail('unsafe_route');
        parse_str(parse_url($link,PHP_URL_QUERY)??'',$query);
        if((isset($query['product_id'])&&(!is_scalar($query['product_id'])||(string)$query['product_id']!==$id))
            ||(isset($query['route'])&&$query['route']!=='product/product'))return self::fail('unsafe_route');
        $image=(string)($row['image_url']??'');$imageBase=$context['image_base_url'];
        $path=rawurldecode(parse_url($image,PHP_URL_PATH)??'');
        if(!self::safeUrl($image,$imageBase)||parse_url($image,PHP_URL_QUERY)!==null
            ||preg_match('~(^|/)cache(/|$)~i',$path))return self::fail('invalid_image');
        $info=$row['image_info']??[];$width=(int)($info['width']??0);$height=(int)($info['height']??0);
        if($width<Images::minimum($context)||$height<Images::minimum($context))return self::fail('image_too_small');
        if($width*$height>64000000||(int)($info['bytes']??0)>16777216)return self::fail('invalid_image');
        try {
            $title=self::text($row['name']??'',150);$description=self::text($row['description']??'',5000);
            $brand=self::text($row['brand']??'',70);$mpn=self::text($row['mpn']??'',70);
        }catch(\InvalidArgumentException $e){return self::fail('invalid_text');}
        if($title===''||$description==='')return self::fail('invalid_text');
        $regular=$row['discount']??$row['price']??null;$special=$row['special']??null;
        if(!is_numeric($regular)||!is_finite((float)$regular)||(float)$regular<0)return self::fail('invalid_price');
        if($special!==null&&$special!=='') {
            if(!is_numeric($special)||!is_finite((float)$special)||(float)$special<0)return self::fail('invalid_price');
            if((float)$special==0)$special=null;
        }else $special=null;
        $effective=$special??$regular;if((float)$effective<=0)return self::fail('invalid_price');
        $tax=(int)($row['tax_class_id']??0);
        try {
            $regularMoney=Pricing::money($regular,$tax,$context);$effectiveMoney=Pricing::money($effective,$tax,$context);
        }catch(\InvalidArgumentException $e){return self::fail($e->getMessage());}
        if((float)$effectiveMoney<=0)return self::fail('invalid_price');
        $sale=$special!==null&&(float)$special<(float)$regular;
        $a=['id'=>$id,'title'=>$title,'description'=>$description,'link'=>$link,'image_link'=>$image,
            'price'=>$sale?$regularMoney:$effectiveMoney,
            'availability'=>(int)($row['quantity']??0)>=max(1,(int)($row['minimum']??1))?'in_stock':'out_of_stock','condition'=>$context['condition']??'new'];
        if($sale)$a['sale_price']=$effectiveMoney;
        $warnings=[];if($width<500||$height<500)$warnings[]='image_under_500';
        $ean=self::gtin($row['ean']??'');$upc=self::gtin($row['upc']??'');
        if($ean&&$upc&&self::identity($ean)!==self::identity($upc)){$warnings[]='conflicting_gtin';$ean=null;$upc=null;}
        $gtin=$ean?:$upc;
        if($gtin&&isset($shared[self::identity($gtin)])){$warnings[]='shared_gtin';$gtin=null;}
        if($gtin)$a['gtin']=$gtin;else $warnings[]='missing_gtin';
        if($brand!=='')$a['brand']=$brand;if($mpn!=='')$a['mpn']=$mpn;
        $level=-1;$categories=[];
        foreach($row['categories']??[] as $category) {
            $google=$context['category_map'][(int)$category['path_id']]??null;if(!$google)continue;
            if((int)$category['level']>$level){$level=(int)$category['level'];$categories=[];}
            if((int)$category['level']===$level)$categories[(string)$google]=true;
        }
        if(count($categories)===1)$a['google_product_category']=(string)array_key_first($categories);
        elseif(count($categories)>1)$warnings[]='ambiguous_category';
        return ['offer'=>$a,'reasons'=>[],'warnings'=>$warnings];
    }
}
