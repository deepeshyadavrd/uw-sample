<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Platform;

/** A dedicated catalog connection: never borrow the storefront connection/transaction. */
final class Database {
    private $db; private $active=false; private $closed=false; private $queries=0;
    public function __construct(\mysqli $db) {$this->db=$db;if(!$db->set_charset('utf8mb4'))throw new \RuntimeException('source_connection_failed');}
    private function command(string $sql) {
        if($this->closed)throw new \RuntimeException('source_closed');
        try {$r=$this->db->query($sql);}catch(\Throwable $e){throw new \RuntimeException('source_query_failed');}
        if($r===false)throw new \RuntimeException('source_query_failed');$this->queries++;return $r;
    }
    public function quote(string $s): string {return "'".$this->db->real_escape_string($s)."'";}
    public function select(string $sql): array {
        // Test SQL structure, not words/punctuation inside correctly escaped native values.
        $structure=preg_replace("~'(?:[^'\\\\]|\\\\.|'')*'|`(?:[^`]|``)*`~s",'',$sql);
        if(!preg_match('/^SELECT\s/i',$structure)||strpos($structure,';')!==false||preg_match('/\b(?:INTO|FOR\s+UPDATE|LOCK\s+IN\s+SHARE|SLEEP|BENCHMARK|GET_LOCK|RELEASE_LOCK)\b/i',$structure))
            throw new \InvalidArgumentException('source_select_only');
        $r=$this->command($sql);$rows=$r->fetch_all(MYSQLI_ASSOC);$r->free();return $rows;
    }
    public function begin(): void {
        if($this->active)throw new \RuntimeException('source_already_started');
        $this->command('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->command('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');$this->active=true;
    }
    public function timezone(string $offset): void {
        if(!preg_match('/^[+-](?:0[0-9]|1[0-4]):[0-5][0-9]$/D',$offset))throw new \InvalidArgumentException('invalid_timezone');
        $this->command('SET time_zone = '.$this->quote($offset));
    }
    public function count(): int {return $this->queries;}
    public function close(): void {
        if($this->closed)return;
        try {if($this->active)$this->db->rollback();}finally {$this->closed=true;$this->db->close();}
    }
    public function __destruct() {$this->close();}
}
