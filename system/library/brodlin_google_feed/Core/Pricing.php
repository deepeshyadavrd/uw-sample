<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Core;

final class Pricing {
    public static function money($value,int $taxClass,array $context): string {
        if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0)throw new \InvalidArgumentException('invalid_price');
        $base=(float)$value;$amount=$base;
        if(!empty($context['tax_enabled'])&&$taxClass) {
            $rates=[];
            foreach($context['tax_rates'][$taxClass]??[] as $rate) {
                if(!isset($rate['tax_rate_id'],$rate['type'],$rate['rate'])||!is_numeric($rate['rate'])
                    ||!is_finite((float)$rate['rate'])||(float)$rate['rate']<0||!in_array($rate['type'],['P','F'],true))
                    throw new \InvalidArgumentException('invalid_tax_rate');
                $rates[(int)$rate['tax_rate_id']]=$rate;
            }
            foreach($rates as $rate)$amount+=$rate['type']==='F'?(float)$rate['rate']:$base*(float)$rate['rate']/100;
        }
        $rate=$context['currency_value']??null;$decimals=$context['decimal_places']??null;
        if(!is_numeric($rate)||!is_finite((float)$rate)||(float)$rate<=0||!is_int($decimals)||$decimals<0||$decimals>4
            ||!preg_match('/^[A-Z]{3}$/D',$context['currency']??''))throw new \InvalidArgumentException('invalid_currency_context');
        $amount*= (float)$rate;
        if(!is_finite($amount)||$amount>1_000_000_000_000)throw new \InvalidArgumentException('invalid_price');
        return number_format(round($amount,$decimals),$decimals,'.','').' '.$context['currency'];
    }

    public static function micros(string $money): array {
        if(!preg_match('/^([0-9]+)(?:\.([0-9]{1,6}))? ([A-Z]{3})$/D',$money,$m))
            throw new \InvalidArgumentException('invalid_money');
        $micros=ltrim($m[1].str_pad($m[2]??'',6,'0'),'0');$micros=$micros===''?'0':$micros;
        $max=(string)PHP_INT_MAX;
        if(strlen($micros)>strlen($max)||(strlen($micros)===strlen($max)&&strcmp($micros,$max)>0))
            throw new \InvalidArgumentException('invalid_money');
        return ['amountMicros'=>$micros,'currencyCode'=>$m[3]];
    }
}
