<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class Profile {
    public const VERSION='1.0.0';
    public const CODE='feed_brodlin_google_feed';
    public const BATCH=500;

    public static function validate(array $input): array {
        $out=['id'=>'','name'=>'','enabled'=>0,'store_id'=>0,'language_id'=>1,'content_language'=>'en',
            'currency'=>'','country_code'=>'','country_id'=>0,'zone_id'=>0,'customer_group_id'=>1,
            'mode'=>'xml','feed_label'=>'','min_image'=>500,'max_excluded'=>5,'max_drop'=>20,'category_map'=>[],
            'account_id'=>'','data_source_id'=>'','project_id'=>'','auth_method'=>'oauth','api_batch'=>50,'condition'=>'new'];
        if(array_diff(array_keys($input),array_keys($out)))throw new \InvalidArgumentException('unknown_profile_field');
        $out=array_replace($out,$input);
        foreach(['id','name','content_language','currency','country_code','mode','feed_label','account_id',
            'data_source_id','project_id','auth_method','condition'] as $key) {
            if(!is_string($out[$key]))throw new \InvalidArgumentException('invalid_'.$key);
            $out[$key]=trim($out[$key]);
        }
        if(!preg_match('/^[a-f0-9]{32}$/D',$out['id']))throw new \InvalidArgumentException('invalid_profile_id');
        $out['name']=str_replace("\u{2014}",' - ',$out['name']);
        if(!preg_match('/^.{1,80}$/usD',$out['name'])||preg_match('/[\x00-\x1f\x7f]/',$out['name']))
            throw new \InvalidArgumentException('invalid_name');
        $bounds=['enabled'=>[0,1],'store_id'=>[0,2147483647],'language_id'=>[1,2147483647],
            'country_id'=>[1,2147483647],'zone_id'=>[0,2147483647],'customer_group_id'=>[1,2147483647],
            'min_image'=>[100,5000],'max_excluded'=>[0,20],'max_drop'=>[0,80],'api_batch'=>[1,100]];
        foreach($bounds as $key=>$range) {
            $v=$out[$key];
            if((!is_int($v)&&!is_string($v))||!preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',(string)$v)
                ||(int)$v<$range[0]||(int)$v>$range[1])throw new \InvalidArgumentException('invalid_'.$key);
            $out[$key]=(int)$v;
        }
        if(!preg_match('/^[a-z]{2}$/D',$out['content_language']))throw new \InvalidArgumentException('invalid_content_language');
        if(!preg_match('/^[A-Z]{3}$/D',$out['currency']))throw new \InvalidArgumentException('invalid_currency');
        if(!preg_match('/^[A-Z]{2}$/D',$out['country_code']))throw new \InvalidArgumentException('invalid_country_code');
        if(!preg_match('/^[A-Z0-9-]{1,20}$/D',$out['feed_label']))throw new \InvalidArgumentException('invalid_feed_label');
        if(!in_array($out['mode'],['xml','api'],true))throw new \InvalidArgumentException('invalid_mode');
        if(!in_array($out['condition'],['new','used','refurbished'],true))throw new \InvalidArgumentException('invalid_condition');
        if(!in_array($out['auth_method'],['oauth','service_account'],true))throw new \InvalidArgumentException('invalid_auth_method');
        foreach(['account_id','data_source_id'] as $key)
            if($out[$key]!==''&&!preg_match('/^[1-9][0-9]{0,19}$/D',$out[$key]))throw new \InvalidArgumentException('invalid_'.$key);
        if($out['project_id']!==''&&!preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/D',$out['project_id']))
            throw new \InvalidArgumentException('invalid_project_id');
        if($out['mode']==='api'&&($out['account_id']===''||$out['data_source_id']===''||$out['project_id']===''))
            throw new \InvalidArgumentException('api_account_and_source_required');
        if(!is_array($out['category_map'])||count($out['category_map'])>1000)throw new \InvalidArgumentException('invalid_category_map');
        $map=[];
        foreach($out['category_map'] as $category=>$google) {
            if(is_array($google)) {
                $category=$google['category_id']??'';$google=$google['google_category_id']??'';
                if($category===''&&$google==='')continue;
            }
            if(!is_scalar($category)||!is_scalar($google)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$category)
                ||!preg_match('/^[1-9][0-9]{0,6}$/D',(string)$google))throw new \InvalidArgumentException('invalid_category_map');
            if(isset($map[(int)$category])&&$map[(int)$category]!== (int)$google)
                throw new \InvalidArgumentException('conflicting_category_map');
            $map[(int)$category]=(int)$google;
        }
        ksort($map);$out['category_map']=$map;
        return $out;
    }

    public static function validateList(array $profiles): array {
        if(count($profiles)>20)throw new \InvalidArgumentException('too_many_profiles');
        $out=[];$identities=[];
        foreach($profiles as $raw) {
            if(!is_array($raw))throw new \InvalidArgumentException('invalid_profile');
            $p=self::validate($raw);
            if(isset($out[$p['id']]))throw new \InvalidArgumentException('duplicate_profile_id');
            if($p['account_id']!=='') {
                $key=$p['account_id'].'/'.$p['content_language'].'/'.$p['feed_label'];
                if(isset($identities[$key]))throw new \InvalidArgumentException('duplicate_inventory_identity');
                $identities[$key]=true;
            }
            $out[$p['id']]=$p;
        }
        return array_values($out);
    }

    public static function baseUrl(string $url): string {
        try {$u=parse_url($url);}catch(\Throwable $e){$u=false;}
        if(!$u||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['pass'])
            ||isset($u['query'])||isset($u['fragment'])||preg_match('/[\x00-\x20\x7f\\\\]/',$url))
            throw new \InvalidArgumentException('invalid_store_url');
        $host=strtolower($u['host']);$path=$u['path']??'/';
        if(preg_match('/[^\x21-\x7e]/',$host)) {
            if(!function_exists('idn_to_ascii'))throw new \InvalidArgumentException('invalid_store_url');
            $host=idn_to_ascii($host,IDNA_DEFAULT,INTL_IDNA_VARIANT_UTS46);
        }
        $candidate='https://'.$host.(isset($u['port'])?':'.$u['port']:'').$path;
        $decoded=rawurldecode($path);
        if(!$host||!filter_var($candidate,FILTER_VALIDATE_URL)||preg_match('~(^|/)\.{1,2}(/|$)|[\\\\\x00-\x20\x7f]~',$decoded)
            ||preg_match('/%(?![a-f0-9]{2})/i',$path)||preg_match('/%25(?:2e|2f|5c|00)/i',$path))
            throw new \InvalidArgumentException('invalid_store_url');
        return rtrim($candidate,'/').'/';
    }

    public static function filename(array $profile): string {
        $p=self::validate($profile);
        return 'brodlin-google-feed-'.$p['id'].'.xml';
    }
}
