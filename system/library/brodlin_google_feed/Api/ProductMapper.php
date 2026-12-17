<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Api;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\Pricing;
use Brodlin\GoogleFeed\Core\Offer;

final class ProductMapper {
    public static function map(array $offer,array $profile): array {
        $p=Profile::validate($profile);
        foreach(['id','title','description','link','image_link','price','availability','condition'] as $key)
            if(!isset($offer[$key])||!is_string($offer[$key])||$offer[$key]==='')throw new \InvalidArgumentException('invalid_api_offer');
        if(!preg_match('/^[1-9][0-9]*$/D',$offer['id'])||!in_array($offer['availability'],['in_stock','out_of_stock'],true)
            ||!in_array($offer['condition'],['new','used','refurbished'],true))throw new \InvalidArgumentException('invalid_api_offer');
        foreach(['link','image_link'] as $field) {
            $u=parse_url($offer[$field]);
            if(!$u||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['pass'])||isset($u['fragment']))throw new \InvalidArgumentException('invalid_api_offer');
        }
        $attrs=['title'=>$offer['title'],'description'=>$offer['description'],'link'=>$offer['link'],'imageLink'=>$offer['image_link'],
            'price'=>Pricing::micros($offer['price']),'availability'=>strtoupper($offer['availability']),'condition'=>strtoupper($offer['condition'])];
        if($attrs['price']['currencyCode']!==$p['currency'])throw new \InvalidArgumentException('api_currency_mismatch');
        if(isset($offer['sale_price'])) {
            $attrs['salePrice']=Pricing::micros($offer['sale_price']);
            if($attrs['salePrice']['currencyCode']!==$p['currency'])throw new \InvalidArgumentException('api_currency_mismatch');
        }
        foreach(['brand'=>'brand','mpn'=>'mpn','google_product_category'=>'googleProductCategory'] as $from=>$to)if(isset($offer[$from]))$attrs[$to]=(string)$offer[$from];
        if(isset($offer['gtin'])) {if(Offer::gtin($offer['gtin'])!==$offer['gtin'])throw new \InvalidArgumentException('invalid_api_offer');$attrs['gtins']=[$offer['gtin']];}
        return ['offerId'=>$offer['id'],'contentLanguage'=>$p['content_language'],'feedLabel'=>$p['feed_label'],'productAttributes'=>$attrs];
    }
}
