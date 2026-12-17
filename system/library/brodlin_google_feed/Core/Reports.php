<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class Reports {
    public static function status(array $state): array {
        return array_intersect_key($state,array_flip(['profile_id','seen','included','excluded','previous','reasons','warnings',
            'sha256','bytes','seconds','finished_at','published','report_saved','warning','error','accepted','pending','rejected','mode','checkpoint_saved']));
    }
    public static function header($stream): void {
        if(fputcsv($stream,['product_id','result','reasons','warnings'])===false)throw new \RuntimeException('report_write_failed');
    }
    public static function entry($stream,array $entry): void {
        if($entry['offer']!==null&&empty($entry['reasons'])&&empty($entry['warnings']))return;
        $row=[(string)($entry['product_id']??''),$entry['offer']===null?'excluded':'included',
            implode(';',$entry['reasons']??[]),implode(';',$entry['warnings']??[])];
        foreach($row as &$cell)if(preg_match('/^[=+@\-\t\r\n]/',$cell))$cell="'".$cell;unset($cell);
        if(fputcsv($stream,$row)===false)throw new \RuntimeException('report_write_failed');
    }
}
