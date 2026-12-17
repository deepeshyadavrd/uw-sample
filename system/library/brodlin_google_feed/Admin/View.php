<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Admin;
use Brodlin\GoogleFeed\I18n\Messages;

final class View {
    private static function e($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function render(array $vm): string {
        $m=$vm['messages'];$p=$vm['profile'];$e=function($s){return self::e($s);};
        $field=function(string $key,string $type='text',bool $technical=true)use($vm,$p,$m,$e): string {
            $id='bf-'.$key;$value=$p[$key]??'';$direction=$technical?' dir="ltr"':'';
            $html='<div class="bf-field"><label for="'.$id.'">'.$e($m[$key]).'</label>';
            if(isset($vm['options'][$key])) {
                $html.='<select id="'.$id.'" class="form-control" name="profile['.$key.']"'.$direction.'>';
                foreach($vm['options'][$key] as $v=>$label)$html.='<option value="'.$e($v).'"'.((string)$v===(string)$value?' selected':'').'>'.$e($label).'</option>';
                $html.='</select>';
            }else $html.='<input id="'.$id.'" class="form-control" type="'.$type.'" name="profile['.$key.']" value="'.$e($value).'"'.$direction.'>';
            return $html.'</div>';
        };
        ob_start();
        ?>
<style>
.bf{--bf-ink:#173344;--bf-muted:#425c69;--bf-accent:#087d82;color:var(--bf-ink);max-width:1180px;margin-inline:auto;padding:24px 28px 48px;font-size:14px;line-height:1.55;overflow-wrap:anywhere}
.bf-brand{display:flex;align-items:center;gap:10px;direction:ltr;width:max-content;max-width:100%;height:28px;margin:0 0 20px}.bf-brand img{display:block;width:110px;height:27px;object-fit:contain}.bf-brand span{width:1px;height:24px;background:#bfc0c3}.bf-brand b{font:italic 600 16px/1 Arial,sans-serif;color:#ef123d;letter-spacing:.4px}
.bf h1{font-size:27px;line-height:1.2;font-weight:600;margin:0 0 12px}.bf h2{font-size:20px;font-weight:600;margin:32px 0 14px}.bf h3{font-size:16px;font-weight:600;margin:24px 0 12px}
.bf p{max-width:78ch;color:var(--bf-muted)}.bf a{color:#086970;text-decoration:underline;text-underline-offset:3px}.bf a:focus-visible,.bf button:focus-visible,.bf input:focus-visible,.bf select:focus-visible,.bf textarea:focus-visible{outline:3px solid #087d82;outline-offset:3px}
.bf ::selection{color:#fff;background:#086970}.bf input,.bf textarea{caret-color:var(--bf-accent)}.bf-nav{display:flex;flex-wrap:wrap;gap:8px 20px;list-style:none;padding:0;margin:16px 0 24px}.bf-nav [aria-current]{font-weight:700;color:var(--bf-ink)}
.bf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 26px}.bf-field{min-width:0}.bf-field label{display:block;font-weight:600;margin-bottom:6px}.bf .form-control{width:100%;max-width:100%;min-height:40px;color:var(--bf-ink);border:1px solid #acbbc3;border-radius:3px;background:#fff;padding:8px 10px;font-size:14px}
.bf textarea{min-height:100px;resize:vertical}.bf fieldset{border:0;padding:0;margin:0;min-width:0}.bf-check{display:flex;align-items:center;gap:10px;margin:20px 0}.bf-check input{width:18px;height:18px}.bf-actions{display:flex;flex-wrap:wrap;gap:10px;margin:22px 0}.bf button{border-radius:3px;padding:9px 16px;border:1px solid #a6b8c0;background:#fff;color:var(--bf-ink);font-weight:600;min-height:40px}.bf button:hover{background:#edf5f5}.bf button.bf-primary{background:var(--bf-accent);border-color:var(--bf-accent);color:#fff}.bf button.bf-primary:hover{background:#06666b}.bf fieldset:disabled button{opacity:.55;cursor:not-allowed}
.bf-note{border:1px solid #c4d3d9;padding:12px 16px;background:#f5f9fa;margin:14px 0}.bf-error{border:1px solid #b65b4a;background:#fff5f2;padding:12px 16px;margin:14px 0}.bf-success{border:1px solid #6d9e82;background:#f2faf5;padding:12px 16px;margin:14px 0}
.bf dl{display:grid;grid-template-columns:minmax(120px,220px) minmax(0,1fr);gap:9px 20px;padding:16px 0;border-block:1px solid #d0dce1}.bf dt{font-weight:500}.bf dd{margin:0;font-variant-numeric:tabular-nums}.bf pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f4f7f8;border:1px solid #c4d3d9;padding:12px;font-size:12px;line-height:1.7;text-align:left}.bf-language{display:flex;flex-wrap:wrap;gap:14px;margin-bottom:18px}.bf code{color:var(--bf-ink);background:#edf3f5}.bf small{font-size:12px}
@media(max-width:720px){.bf{padding:20px 14px 36px}.bf-grid{grid-template-columns:minmax(0,1fr);gap:16px}.bf h1{font-size:23px}.bf dl{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}
</style>
<main class="bf" dir="<?= $e($m['direction']) ?>" lang="<?= $e($vm['locale']) ?>">
<?= Brand::render() ?>
<h1><?= $e($m['title']) ?></h1>
<p><?= $e($m['candidate_help']) ?> <bdi dir="ltr">1.0.0 CANDIDATE</bdi></p>
<nav class="bf-language" aria-label="Interface language"><?php foreach($vm['languages'] as $link): ?><a href="<?= $e($link['url']) ?>" lang="<?= $e($link['locale']) ?>"><?= $e($link['name']) ?></a><?php endforeach ?></nav>
<?php if($vm['error']!==''): ?><div class="bf-error" role="alert"><?= $e(Messages::error($m,$vm['error'])) ?></div><?php endif ?>
<?php if($vm['success']!==''): ?><div class="bf-success" role="status"><?= $e($m[$vm['success']]??$vm['success']) ?></div><?php endif ?>
<?php if(!$vm['modify']): ?><div class="bf-note"><?= $e($m['readonly']) ?></div><?php endif ?>
<h2><?= $e($m['profiles']) ?></h2>
<nav><ul class="bf-nav"><?php foreach($vm['links'] as $link): ?><li><a href="<?= $e($link['url']) ?>"<?= !empty($link['active'])?' aria-current="page"':'' ?>><?= $e($link['name']) ?></a></li><?php endforeach ?></ul></nav>
<form method="post" action="<?= $e($vm['action']) ?>" autocomplete="off">
<input type="hidden" name="csrf" value="<?= $e($vm['csrf']) ?>"><input type="hidden" name="profile[id]" value="<?= $e($p['id']) ?>">
<fieldset<?= !$vm['modify']?' disabled':'' ?>>
<?= $field('name','text',false) ?>
<label class="bf-check"><input type="checkbox" name="profile[enabled]" value="1"<?= $p['enabled']?' checked':'' ?>><?= $e($m['enabled']) ?></label>
<h2><?= $e($m['publishing']) ?></h2>
<div class="bf-grid"><?php
        $local=$vm;$local['options']['mode']=['xml'=>'XML','api'=>'Merchant API'];$local['options']['condition']=['new'=>$m['new'],'used'=>$m['used'],'refurbished'=>$m['refurbished']];
        foreach(['mode','condition'] as $key){echo '<div class="bf-field"><label for="bf-'.$key.'">'.$e($m[$key]).'</label><select class="form-control" id="bf-'.$key.'" name="profile['.$key.']">';foreach($local['options'][$key] as $value=>$label)echo '<option value="'.$e($value).'"'.($p[$key]===$value?' selected':'').'>'.$e($label).'</option>';echo '</select></div>';}
?></div>
<h2><?= $e($m['catalog']) ?></h2><p><?= $e($m['native_help']) ?></p>
<div class="bf-grid"><?php foreach(['store_id','language_id','content_language','currency','country_id','country_code','zone_id','customer_group_id','feed_label','min_image','max_excluded','max_drop'] as $key)echo $field($key); ?></div>
<p><?= $e($m['engine_help']) ?></p>
<div class="bf-field"><label for="bf-category-map"><?= $e($m['category_map']) ?></label><textarea class="form-control" id="bf-category-map" dir="ltr" name="profile[category_map_json]"><?= $e(json_encode((object)$p['category_map'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)) ?></textarea><p><small><?= $e($m['category_help']) ?></small></p></div>
<section id="bf-api"<?= $p['mode']!=='api'?' hidden':'' ?>>
<h2><?= $e($m['connection']) ?></h2><p><?= $e($m['api_help']) ?></p>
<div class="bf-grid"><?php foreach(['account_id','data_source_id','project_id','api_batch'] as $key)echo $field($key); ?>
<div class="bf-field"><label for="bf-auth-method"><?= $e($m['auth_method']) ?></label><select id="bf-auth-method" class="form-control" name="profile[auth_method]"><option value="oauth"<?= $p['auth_method']==='oauth'?' selected':'' ?>>OAuth 2.0</option><option value="service_account"<?= $p['auth_method']==='service_account'?' selected':'' ?>><?= $e($m['service_account']) ?></option></select></div>
<?php foreach(['client_id','client_secret','redirect_uri'] as $key): ?><div class="bf-field"><label for="bf-<?= $e($key) ?>"><?= $e($m[$key]) ?></label><input id="bf-<?= $e($key) ?>" class="form-control" dir="ltr" type="<?= $key==='client_secret'?'password':'text' ?>" name="credentials[<?= $e($key) ?>]" value="<?= $e($vm['secrets'][$key]??'') ?>" autocomplete="new-password"></div><?php endforeach ?>
</div><div class="bf-field"><label for="bf-service-account"><?= $e($m['service_account']) ?></label><textarea class="form-control" id="bf-service-account" dir="ltr" name="credentials[service_account]" spellcheck="false"><?= $e($vm['secrets']['service_account']??'') ?></textarea></div>
<p><small><?= $e($m['secret_help']) ?></small></p><p><?= $e($m['api_partial_help']) ?></p>
</section>
<div class="bf-actions"><button type="submit" class="bf-primary" name="action" value="save"><?= $e($m['save']) ?></button>
<?php if(!$vm['new']): ?><button type="submit" name="action" value="remove_profile"><?= $e($m['remove_profile']) ?></button><?php endif ?></div>
<?php if(!$vm['new']&&$p['mode']==='api'): ?><div class="bf-actions"><?php foreach(['check_connection','authorize','refresh_product_status','disconnect'] as $key): ?><button type="submit" name="action" value="<?= $e($key) ?>"><?= $e($m[$key]) ?></button><?php endforeach ?></div>
<?php if(!empty($vm['processed']['next_page_token'])): ?><button type="submit" name="action" value="next_product_status"><?= $e($m['next_product_status']) ?></button><?php endif ?>
<?php if($vm['target']): ?><input type="hidden" name="target_hash" value="<?= $e($vm['target']['target_hash']) ?>"><pre dir="ltr"><?= $e(json_encode($vm['target'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)) ?></pre><button type="submit" name="action" value="confirm_target"><?= $e($m['confirm_target']) ?></button><?php endif ?>
<?php endif ?>
</fieldset></form>
<h2><?= $e($m['results']) ?></h2>
<?php if(!$vm['result']): ?><p><?= $e($m['no_results']) ?></p><?php else: ?><dl><?php foreach(['seen','included','excluded','accepted','pending','rejected','finished_at'] as $key)if(isset($vm['result'][$key])): ?><dt><?= $e($m[$key]) ?></dt><dd><bdi dir="ltr"><?= $e($vm['result'][$key]) ?></bdi></dd><?php endif ?></dl><?php endif ?>
<?php if($vm['csv_url']!==''): ?><a href="<?= $e($vm['csv_url']) ?>"><?= $e($m['download_csv']) ?></a><?php endif ?>
<?php if(!empty($vm['processed'])): ?><h3><?= $e($m['processing']) ?></h3>
<?php foreach($vm['processed']['products']??[] as $product): ?><p><bdi dir="ltr"><?= $e($product['id']) ?></bdi>: <?= $e($m[($product['free_listings']??'unknown').'_status']??$m['unknown_status']) ?>
<?php foreach($product['issues']??[] as $issue): ?><br><bdi dir="ltr"><?= $e($issue['code']) ?></bdi>: <?= $e($issue['description']) ?><?php endforeach ?></p><?php endforeach ?>
<?php if(empty($vm['processed']['complete'])): ?><p><?= $e($m['page_incomplete']) ?></p><?php endif ?><?php endif ?>
<?php if($p['mode']==='xml'): ?><h3><?= $e($m['public_url']) ?></h3><pre dir="ltr"><?= $e($vm['public_url']) ?></pre><?php endif ?>
<h2><?= $e($m['schedule']) ?></h2><p><?= $e($m['schedule_help']) ?></p>
<?php foreach($vm['commands'] as $key=>$command): ?><h3><?= $e($m[$key]) ?></h3><pre dir="ltr"><?= $e($command) ?></pre><?php endforeach ?>
</main>
<script>
(function(){var mode=document.getElementById('bf-mode');var section=document.getElementById('bf-api');if(mode&&section){mode.addEventListener('change',function(){section.hidden=mode.value!=='api';});}})();
</script>
<noscript><style>#bf-api{display:block}</style></noscript>
<?php
        return ob_get_clean();
    }
}
