<?php
declare(strict_types=1);
require __DIR__.'/config/session.php';
require_admin_access($currentUser);
require __DIR__.'/config/analiz.php';
$activePage='sorgular'; $pageTitle='SQL sorguları'; $pageCss='analiz.css';
$desc='Bir analiz seçin. Parametreleri değiştirip sorguyu güncel verilerle çalıştırın.';
$list=catalog(); 
$n=filter_input(INPUT_GET,'no',FILTER_VALIDATE_INT) ?? 1;
if(!isset($list[$n-1])){http_response_code(400);exit('Geçersiz sorgu numarası.');}
$inputs=analysis_inputs($n); $q=$list[$n-1]; $vals=[]; $result=null; $error=null;
foreach($q['params'] as $k) $vals[$k]=is_string($_GET[$k]??null)?trim($_GET[$k]):$inputs[$k][2];
if(isset($_GET['calistir'])){
    try { $result=analysis_run($q,$vals); }
    catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){app_log_error($e,'SQL');$error='Sorgu tamamlanamadı. Veritabanını kontrol edin.';}
}
require __DIR__.'/layout/analiz-bas.php';
?>
<div class="split">
<nav class="box choices" aria-label="Sorgu listesi">
<?php foreach($list as $i=>$item): ?>
<a class="<?=$n===$i+1?'chosen':''?>" href="?no=<?=$i+1?>"><b><?=sprintf('%02d',$i+1)?></b> <?=e($item['title'])?></a>
<?php endforeach; ?></nav>
<section class="box detail">
<span class="eyebrow">SORGU <?=sprintf('%02d',$n)?> · <?=e($q['tech'])?></span>
<h2><?=e($q['title'])?></h2><p><?=e($q['why'])?></p>
<form class="filters"><input type="hidden" name="no" value="<?=$n?>">
<?php foreach($q['params'] as $i=>$k): [$label,$type]=$inputs[$k]; ?>
<label><?=e($label)?> <small>$<?=$i+1?></small>
<?php if($type==='select'): ?><select name="durum"><option value="">Tümü</option>
<?php foreach(['beklemede','onaylandi','yolda','teslim','reddedildi'] as $s): ?>
<option value="<?=$s?>" <?=$vals[$k]===$s?'selected':''?>><?=e(status_label($s))?></option>
<?php endforeach; ?></select>
<?php else: ?><input type="<?=$type?>" name="<?=$k?>" value="<?=e($vals[$k])?>" <?=$type==='text'?'maxlength="64"':'required'?>></label>
<?php endif; if($type==='select') echo '</label>'; endforeach; ?>
<button class="btn btnPrimary" name="calistir" value="1">Çalıştır</button>
<a class="btn btnDefault" href="?no=<?=$n?>">Sıfırla</a></form>
<details open><summary>SQL kodu</summary><pre><?=e($q['sql'])?></pre></details>
<?php if($error): ?><p role="alert"><?=e($error)?></p>
<?php elseif($result!==null): ?><h3 id="count"><?=count($result)?> kayıt</h3>
<?php if(!$result): ?><p>Bu ölçütlerde kayıt bulunamadı.</p><?php else: ?>
<div class="scroll"><table><thead><tr><?php foreach(array_keys($result[0]) as $col): ?><th><?=e(str_replace('_',' ',$col))?></th><?php endforeach;?></tr></thead>
<tbody><?php foreach($result as $row): ?><tr><?php foreach($row as $cell): ?><td><?=e($cell??'—')?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div>
<?php endif; endif; ?>
</section></div>
<?php require __DIR__.'/layout/analiz-son.php'; ?>
