<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class XmlPublisher {
    private $state;
    private const NS='http://base.google.com/ns/1.0';
    private const TAGS=['id','title','description','link','image_link','availability','price','sale_price',
        'condition','brand','mpn','gtin','google_product_category'];
    public function __construct(PrivateState $state){$this->state=$state;}
    public static function validate(string $file): int {
        PrivateState::plainFile($file);$old=libxml_use_internal_errors(true);$reader=new \XMLReader();$count=0;$ids=[];$item=false;$root=false;
        try {
            if(!$reader->open($file,null,LIBXML_NONET))throw new \RuntimeException('invalid_xml');
            $reader->setParserProperty(\XMLReader::LOADDTD,false);$reader->setParserProperty(\XMLReader::SUBST_ENTITIES,false);
            while($reader->read()) {
                if(in_array($reader->nodeType,[\XMLReader::DOC_TYPE,\XMLReader::ENTITY_REF],true))throw new \RuntimeException('invalid_xml');
                if($reader->nodeType===\XMLReader::ELEMENT) {
                    if($reader->depth===0){if($reader->name!=='rss'||$root)throw new \RuntimeException('invalid_xml');$root=true;}
                    if($reader->name==='item') {if($reader->depth!==2||$item)throw new \RuntimeException('invalid_xml');$item=true;$count++;}
                    if($reader->localName==='id'&&$reader->namespaceURI===self::NS) {
                        $id=$reader->readString();if(!$item||!preg_match('/^[1-9][0-9]*$/D',$id)||isset($ids[$id]))throw new \RuntimeException('invalid_xml');
                        $ids[$id]=true;
                    }
                }
                if($reader->nodeType===\XMLReader::END_ELEMENT&&$reader->name==='item')$item=false;
            }
            if(!$root||$item||count($ids)!==$count||libxml_get_errors())throw new \RuntimeException('invalid_xml');return $count;
        }finally {$reader->close();libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    public function build(iterable $entries,array $context,bool $publish): array {
        $profile=Profile::validate($context['profile']??[]);$id=$profile['id'];
        if($publish&&!$profile['enabled'])throw new \RuntimeException('profile_disabled');
        if($publish&&$profile['mode']!=='xml')throw new \RuntimeException('transport_mismatch');
        $lock=$this->state->lock($id);$temp=null;$xml=null;$committed=false;$diagnostic=null;$diagnosticTemp=null;
        try {
            $file=$this->state->publicPath($profile);$previous=is_file($file)?self::validate($file):0;
            $diagnosticFile=$this->state->profilePath($id).'/diagnostics.csv';PrivateState::plainFile($diagnosticFile);
            $diagnosticTemp=$diagnosticFile.'.new.'.bin2hex(random_bytes(12));
            $diagnostic=@fopen($diagnosticTemp,'xb');if(!$diagnostic)throw new \RuntimeException('report_write_failed');@chmod($diagnosticTemp,0600);Reports::header($diagnostic);
            $temp=dirname($file).'/.'.basename($file).'.new.'.bin2hex(random_bytes(12));
            $handle=@fopen($temp,'xb');if(!$handle)throw new \RuntimeException('export_not_writable');fclose($handle);@chmod($temp,0600);
            $xml=new \XMLWriter();if(!$xml->openUri($temp))throw new \RuntimeException('export_not_writable');
            $xml->startDocument('1.0','UTF-8');$xml->startElement('rss');$xml->writeAttribute('version','2.0');$xml->writeAttribute('xmlns:g',self::NS);
            $xml->startElement('channel');$xml->writeElement('title',Offer::text($context['store_name']??'Brodlin product feed',150));
            $xml->writeElement('link',Profile::baseUrl($context['base_url']??''));$xml->writeElement('description','Scheduled product catalog');
            $seen=0;$included=0;$excluded=0;$ids=[];$reasons=[];$warnings=[];$started=microtime(true);
            foreach($entries as $entry) {
                if(!is_array($entry)||!array_key_exists('offer',$entry))throw new \RuntimeException('invalid_catalog_entry');
                Reports::entry($diagnostic,$entry);
                $seen++;
                foreach($entry['warnings']??[] as $code)$warnings[$code]=($warnings[$code]??0)+1;
                if($entry['offer']===null) {
                    $excluded++;foreach($entry['reasons']??['unspecified_exclusion'] as $code)$reasons[$code]=($reasons[$code]??0)+1;continue;
                }
                $offer=$entry['offer'];$offerId=(string)($offer['id']??'');
                if(!preg_match('/^[1-9][0-9]*$/D',$offerId))throw new \RuntimeException('invalid_offer_id');
                if(isset($ids[$offerId]))throw new \RuntimeException('duplicate_offer_id');$ids[$offerId]=true;
                foreach(['title','description','link','image_link','price','availability','condition'] as $required)
                    if(!isset($offer[$required])||!is_string($offer[$required])||$offer[$required]==='')throw new \RuntimeException('invalid_offer');
                $xml->startElement('item');foreach(self::TAGS as $tag)if(isset($offer[$tag]))$xml->writeElement('g:'.$tag,(string)$offer[$tag]);$xml->endElement();$included++;
                if($included%Profile::BATCH===0)$xml->flush();
            }
            $xml->endElement();$xml->endElement();$xml->endDocument();$xml->flush();$xml=null;
            if($seen===0||$included===0)throw new \RuntimeException('empty_catalog');
            if($excluded*100>$seen*$profile['max_excluded'])throw new \RuntimeException('excluded_ratio_guard');
            if($previous>0&&$included*100<$previous*(100-$profile['max_drop']))throw new \RuntimeException('catalog_drop_guard');
            if(self::validate($temp)!==$included)throw new \RuntimeException('invalid_xml');
            $record=['profile_id'=>$id,'seen'=>$seen,'included'=>$included,'excluded'=>$excluded,'previous'=>$previous,
                'reasons'=>$reasons,'warnings'=>$warnings,'sha256'=>hash_file('sha256',$temp),'bytes'=>filesize($temp),
                'seconds'=>round(microtime(true)-$started,4),'finished_at'=>gmdate('c'),'published'=>false,'report_saved'=>false];
            if($publish) {
                $this->state->publicPath($profile);@chmod($temp,0644);
                if(!@rename($temp,$file))throw new \RuntimeException('atomic_replace_failed');
                $temp=null;$committed=true;$record['published']=true;
            }
            try {
                if(!fflush($diagnostic))throw new \RuntimeException('report_write_failed');fclose($diagnostic);$diagnostic=null;
                PrivateState::plainFile($diagnosticFile);if(!@rename($diagnosticTemp,$diagnosticFile))throw new \RuntimeException('report_write_failed');$diagnosticTemp=null;
                $record['report_saved']=true;$this->state->writeJson($id,'last-run.json',$record);
            }
            catch(\Throwable $e){$record['report_saved']=false;$record['warning']='report_write_failed';}
            return $record;
        }catch(\Throwable $e) {
            if(!$committed)try {$this->state->writeJson($id,'last-failure.json',['finished_at'=>gmdate('c'),'published'=>false,'error'=>$e->getMessage()]);}catch(\Throwable $ignore){}
            throw $e;
        }finally {
            $xml=null;if($temp!==null&&is_file($temp))@unlink($temp);
            if(is_resource($diagnostic))fclose($diagnostic);if($diagnosticTemp!==null&&is_file($diagnosticTemp))@unlink($diagnosticTemp);
            $this->state->unlock($lock);
        }
    }
}
