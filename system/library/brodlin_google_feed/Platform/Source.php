<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Platform;
use Brodlin\GoogleFeed\Core\Profile;
use Brodlin\GoogleFeed\Core\Images;

abstract class Source implements Adapter {
    protected $family; private $db; private $prefix; private $options; private $context; private $images; private $urls;
    private $tables=['product','product_description','product_to_store','setting','language','currency','store','country','zone',
        'manufacturer','product_discount','product_special','product_image','product_option','option','product_to_category',
        'category_path','tax_rule','tax_rate','tax_rate_to_customer_group','zone_to_geo_zone','geo_zone'];
    public function __construct(\mysqli $connection,string $prefix,array $options) {
        if(!preg_match('/^[a-zA-Z0-9_]{0,40}$/D',$prefix))throw new \InvalidArgumentException('invalid_database_prefix');
        $this->db=new Database($connection);$this->prefix=$prefix;$this->options=$options;
    }
    private function table(string $name): string {return '`'.$this->prefix.$name.'`';}
    private function rowsOf(string $sql): array {return $this->db->select($sql);}
    private function quote(string $s): string {return $this->db->quote($s);}
    private function preflight(): void {
        $tables=$this->tables;$tables[]=$this->family===2?'url_alias':'seo_url';
        $this->db->begin();
        foreach($tables as $table) {
            // Acquire metadata locks inside our read-only transaction before trusting its engine.
            $this->rowsOf('SELECT 1 FROM '.$this->table($table).' LIMIT 0');
            $r=$this->rowsOf('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='.$this->quote($this->prefix.$table));
            if(count($r)!==1||$r[0]['ENGINE']!=='InnoDB')throw new \RuntimeException('source_requires_innodb');
        }
    }
    public function context(array $profile): array {
        if($this->context!==null)throw new \RuntimeException('source_already_started');
        $p=Profile::validate($profile);
        try {
            $this->preflight();$store=$p['store_id'];$config=[];
            foreach($this->rowsOf('SELECT `key`,`value`,serialized FROM '.$this->table('setting').
                " WHERE code='config' AND (store_id=0 OR store_id=".$store.') ORDER BY store_id,setting_id') as $r) {
                $value=$r['serialized']?json_decode($r['value'],true):$r['value'];
                if($r['serialized']&&json_last_error()!==JSON_ERROR_NONE)throw new \RuntimeException('invalid_native_setting');
                $config[$r['key']]=$value;
            }
            if($this->family>=3&&!empty($config['config_timezone'])) {
                try {$zone=new \DateTimeZone($config['config_timezone']);$offset=(new \DateTimeImmutable('now',$zone))->format('P');}
                catch(\Throwable $e){throw new \RuntimeException('invalid_native_timezone');}
                $this->db->timezone($offset);
            }
            if($store===0)$base=$this->options['store_url']??'';
            else {
                $stores=$this->rowsOf('SELECT * FROM '.$this->table('store').' WHERE store_id='.$store);
                if(count($stores)!==1)throw new \RuntimeException('unknown_store');
                $base=$stores[0]['ssl']??$stores[0]['url'];if($base==='')$base=$stores[0]['url'];
            }
            $base=Profile::baseUrl((string)$base);
            $language=$this->rowsOf('SELECT * FROM '.$this->table('language').' WHERE language_id='.$p['language_id'].' AND status=1');
            if(count($language)!==1)throw new \RuntimeException('inactive_language');
            $locale=$language[0]['code'];
            if(isset($this->options['language_root'])) {
                $root=realpath($this->options['language_root']);
                $entry=$this->family===4?'default.php':$locale.'.php';
                if($root===false||!preg_match('/^[a-zA-Z0-9_-]{2,40}$/D',$locale)||!is_file($root.'/'.$locale.'/'.$entry))
                    throw new \RuntimeException('catalog_language_pack_missing');
            }
            if(substr($locale,0,2)!==$p['content_language'])throw new \RuntimeException('language_code_mismatch');
            if($this->family<4&&$locale!==($config['config_language']??''))throw new \RuntimeException('unsupported_landing_language');
            if($p['currency']!==($config['config_currency']??''))throw new \RuntimeException('unsupported_landing_currency');
            $currencies=$this->rowsOf('SELECT * FROM '.$this->table('currency').' WHERE code='.$this->quote($p['currency']).' AND status=1');
            if(count($currencies)!==1||(float)$currencies[0]['value']<=0)throw new \RuntimeException('inactive_currency');
            if($p['customer_group_id']!==(int)($config['config_customer_group_id']??0))throw new \RuntimeException('unsupported_public_group');
            if(!empty($config['config_customer_price']))throw new \RuntimeException('public_prices_require_login');
            $countries=$this->rowsOf('SELECT iso_code_2 FROM '.$this->table('country').' WHERE country_id='.$p['country_id'].' AND status=1');
            if(count($countries)!==1||$countries[0]['iso_code_2']!==$p['country_code'])throw new \RuntimeException('invalid_country');
            if($p['country_id']!==(int)($config['config_country_id']??0)||$p['zone_id']!==(int)($config['config_zone_id']??0))
                throw new \RuntimeException('unsupported_landing_tax_address');
            if($p['zone_id']!==0&&!$this->rowsOf('SELECT zone_id FROM '.$this->table('zone').' WHERE zone_id='.$p['zone_id'].' AND country_id='.$p['country_id'].' AND status=1'))
                throw new \RuntimeException('invalid_zone');
            $clock=$this->rowsOf('SELECT NOW() AS sql_now, UTC_TIMESTAMP() AS utc_now')[0];
            $c=array_merge($p,['base_url'=>$base,'image_base_url'=>$base.'image/','locale'=>$locale,
                'currency_value'=>(float)$currencies[0]['value'],'decimal_places'=>(int)$currencies[0]['decimal_place'],
                'tax_enabled'=>!empty($config['config_tax']),'now'=>str_replace(' ','T',$clock['utc_now']).'Z',
                'sql_now'=>$clock['sql_now'],'tax_rates'=>$this->taxRates($config,$p),
                'store_name'=>(string)($config['config_name']??'OpenCart'),'family'=>$this->family,'profile'=>$p]);
            $this->images=new Images((string)($this->options['image_root']??''),$c['image_base_url']);
            $this->urls=new Urls($this->family,$base,$store,$p['language_id'],$locale,!empty($config['config_seo_url']));
            $this->context=$c;return $c;
        }catch(\Throwable $e){$this->close();throw $e;}
    }
    private function taxRates(array $config,array $p): array {
        $types=['store'];$default=$config['config_tax_default']??'';
        if(in_array($default,['shipping','payment'],true))array_unshift($types,$default);
        $out=[];
        foreach($types as $based) {
            $sql='SELECT r.tax_class_id,t.tax_rate_id,t.type,t.rate FROM '.$this->table('tax_rule').' r JOIN '.$this->table('tax_rate').' t ON t.tax_rate_id=r.tax_rate_id'.
                ' JOIN '.$this->table('tax_rate_to_customer_group').' g ON g.tax_rate_id=t.tax_rate_id'.
                ' JOIN '.$this->table('zone_to_geo_zone').' z ON z.geo_zone_id=t.geo_zone_id'.
                ' JOIN '.$this->table('geo_zone').' gz ON gz.geo_zone_id=t.geo_zone_id WHERE r.based='.$this->quote($based).
                ' AND g.customer_group_id='.$p['customer_group_id'].' AND z.country_id='.$p['country_id'].
                ' AND (z.zone_id=0 OR z.zone_id='.$p['zone_id'].') ORDER BY r.priority';
            foreach($this->rowsOf($sql) as $r)$out[(int)$r['tax_class_id']][(int)$r['tax_rate_id']]=$r;
        }
        foreach($out as &$rates)$rates=array_values($rates);unset($rates);return $out;
    }
    private function joins(array $c): string {
        return ' FROM '.$this->table('product').' p JOIN '.$this->table('product_to_store').' s ON s.product_id=p.product_id'.
            ' JOIN '.$this->table('product_description').' d ON d.product_id=p.product_id AND d.language_id='.$c['language_id'];
    }
    private function filter(array $c): string {
        return 's.store_id='.$c['store_id'].' AND p.status=1 AND p.date_available<='.$this->quote($c['sql_now']);
    }
    public function sharedGtins(array $context): array {
        $c=$this->checked($context);$expressions=[];
        foreach(['ean','upc'] as $field)$expressions[]="SELECT p.product_id,LPAD(REPLACE(REPLACE(p.`$field`,' ',''),'-',''),14,'0') AS identity".
            $this->joins($c).' WHERE '.$this->filter($c)." AND LENGTH(REPLACE(REPLACE(p.`$field`,' ',''),'-','')) IN (8,12,13,14)";
        $rows=$this->rowsOf('SELECT identity FROM ('.implode(' UNION ALL ',$expressions).') ids GROUP BY identity HAVING COUNT(DISTINCT product_id)>1');
        return array_fill_keys(array_column($rows,'identity'),true);
    }
    private function checked(array $c): array {
        if($this->context===null||$this->context!==$c)throw new \RuntimeException('source_context_mismatch');return $this->context;
    }
    public function rows(array $context): \Generator {
        $c=$this->checked($context);$last=0;$group=$c['customer_group_id'];$now=$this->quote($c['sql_now']);
        while(true) {
            $dated=" AND ((date_start='0000-00-00' OR date_start<$now) AND (date_end='0000-00-00' OR date_end>$now))";
            $sql='SELECT p.*,d.name,d.description,m.name AS brand,'.
                '(SELECT price FROM '.$this->table('product_discount')." WHERE product_id=p.product_id AND customer_group_id=$group AND quantity=1$dated ORDER BY priority,price LIMIT 1) discount,".
                '(SELECT price FROM '.$this->table('product_special')." WHERE product_id=p.product_id AND customer_group_id=$group$dated ORDER BY priority,price LIMIT 1) special,".
                '(SELECT COUNT(*) FROM '.$this->table('product_option').' po JOIN '.$this->table('option')." o ON o.option_id=po.option_id WHERE po.product_id=p.product_id AND po.required=1 AND o.type IN ('select','radio','checkbox','image')) AS required_options".
                $this->joins($c).' LEFT JOIN '.$this->table('manufacturer').' m ON m.manufacturer_id=p.manufacturer_id'.
                ' WHERE '.$this->filter($c).' AND p.product_id>'.$last.' ORDER BY p.product_id LIMIT '.Profile::BATCH;
            $rows=$this->rowsOf($sql);if(!$rows)break;
            $ids=array_column($rows,'product_id');$in=implode(',',array_map('intval',$ids));
            $aliases=$this->aliases($c,$ids);$categories=[];$extra=[];
            foreach($this->rowsOf('SELECT pc.product_id,cp.path_id,cp.level FROM '.$this->table('product_to_category').' pc JOIN '.$this->table('category_path').
                ' cp ON cp.category_id=pc.category_id WHERE pc.product_id IN ('.$in.')') as $r)$categories[(int)$r['product_id']][]=$r;
            foreach($this->rowsOf('SELECT product_id,image FROM '.$this->table('product_image').' WHERE product_id IN ('.$in.') ORDER BY sort_order,product_image_id') as $r)
                $extra[(int)$r['product_id']][]=$r['image'];
            foreach($rows as $r) {
                $id=(int)$r['product_id'];$last=$id;
                $r['link']=$this->urls->product($id,$aliases);$r['route_safe']=true;
                $r['categories']=$categories[$id]??[];$r['image_url']='';$r['image_info']=[];
                $small=null;
                foreach(array_merge([(string)$r['image']],$extra[$id]??[]) as $file) {
                    $image=$this->images->inspect($file);if(!$image)continue;
                    if($small===null)$small=$image;
                    if($image['width']>=Images::minimum($c)&&$image['height']>=Images::minimum($c)){$small=$image;break;}
                }
                if($small){$r['image_url']=$small['url'];$r['image_info']=$small;}
                yield $r;
            }
        }
    }
    private function aliases(array $c,array $ids): array {
        $table=$this->table($this->family===2?'url_alias':'seo_url');
        $condition=$this->family===4?"`key`='product_id' AND `value` IN (".implode(',',array_map(function($id){return $this->quote((string)$id);},$ids)).')'
            :'`query` IN ('.implode(',',array_map(function($id){return $this->quote('product_id='.$id);},$ids)).')';
        $scope=$this->family===2?'1':'store_id='.$c['store_id'];
        $own=$this->rowsOf('SELECT * FROM '.$table.' WHERE '.$scope.' AND '.$condition);
        $keywords=array_unique(array_column($own,'keyword'));if(!$keywords)return [];
        $matches=[];
        foreach($keywords as $keyword) {
            $matches[]='keyword='.$this->quote($keyword);
            if($this->family===4)$matches[]="keyword LIKE ".$this->quote('%/'.str_replace(['=','%','_'],['==','=%','=_'],$keyword))." ESCAPE '='";
        }
        return $this->rowsOf('SELECT * FROM '.$table.' WHERE '.$scope.' AND ('.implode(' OR ',$matches).')');
    }
    public function queries(): int {return $this->db->count();}
    public function close(): void {$this->db->close();}
    public function __destruct() {$this->close();}
}
