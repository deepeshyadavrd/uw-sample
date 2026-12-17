<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;
use Brodlin\GoogleFeed\Platform\Adapter;

final class Catalog {
    private $adapter; private $profile; private $context; private $started=false; private $closed=false;
    public function __construct(Adapter $adapter,array $profile) {$this->adapter=$adapter;$this->profile=Profile::validate($profile);}
    public function context(): array {
        if($this->closed)throw new \RuntimeException('catalog_closed');
        if($this->context===null) {
            try {$this->context=$this->adapter->context($this->profile);}
            catch(\Throwable $e){$this->close();throw $e;}
        }
        return $this->context;
    }
    public function entries(): \Generator {
        if($this->started)throw new \RuntimeException('catalog_already_read');
        $this->started=true;
        try {
            $context=$this->context();$shared=$this->adapter->sharedGtins($context);
            foreach($this->adapter->rows($context) as $row) {
                if($this->closed)throw new \RuntimeException('catalog_closed');
                $entry=Offer::normalize($row,$context,$shared);
                $entry['product_id']=(string)($row['product_id']??'');yield $entry;
            }
        }finally {$this->close();}
    }
    public function close(): void {if(!$this->closed){$this->closed=true;$this->adapter->close();}}
    public function __destruct() {$this->close();}
}
