<?php
declare(strict_types=1);
require __DIR__.'/config/session.php';
require_admin_access($currentUser);
require __DIR__.'/config/analiz.php';
$activePage='grafikler'; $pageTitle='Transfer analizi'; $pageCss='analiz.css';
$desc='Açılış tarihine göre talep hacmi, teslimat süresi ve iş yoğunluğu.';
$list=catalog(); $inputs=analysis_inputs();
$dates=['bas'=>$_GET['bas']??$inputs['bas'][2],'son'=>$_GET['son']??$inputs['son'][2]];
$sets=[]; $error=null;
try{
    for($i=0;$i<5;$i++) $sets[]=analysis_run($list[$i],$dates);
}catch(InvalidArgumentException $e){$error=$e->getMessage();}
catch(Throwable $e){app_log_error($e,'grafik');$error='Analiz yüklenemedi.';}
require __DIR__.'/layout/analiz-bas.php';
?>
<form class="filters box">
<?php foreach($dates as $k=>$v):?><label><?=e($inputs[$k][0])?><input type="date" name="<?=$k?>" value="<?=e(is_string($v)?$v:'')?>" required></label><?php endforeach;?>
<button class="btn btnPrimary">Uygula</button><a class="btn btnDefault" href="grafikler.php">Tüm dönem</a>
<?php if(!$error):?><strong><?=array_sum(array_column($sets[2],'talep'))?> transfer talebi</strong><?php endif;?>
</form>
<?php if($error):?><p role="alert"><?=e($error)?></p><?php else: ?>
<div class="plots">
<?php foreach([1,2,0,3,4] as $i):
 $rows=$sets[$i]; $max=max([1,...array_column($rows,'talep')]); $total=array_sum(array_column($rows,'talep')); ?>
<section class="box plot p<?=$i?>"><header><h3><?=e($list[$i]['title'])?></h3>
<a href="sorgular.php?<?=e(http_build_query(['no'=>$i+1,'calistir'=>1]+$dates))?>">SQL 0<?=$i+1?> ↗</a></header>
<?php if(!$total):?><p>Bu dönemde kayıt yok.</p>
<?php elseif($i===0):foreach($rows as $r):?>
<div class="bar"><span><?=e($r['il'])?></span><div><i style="width:<?=100*$r['talep']/$max?>%"></i></div><b><?=$r['talep']?></b></div>
<?php endforeach; elseif($i===1):
 $pts=[];foreach($rows as $j=>$r){$x=39+($j*486/max(1,count($rows)-1));$y=152-127*$r['talep']/$max;$pts[]=[$x,$y];}
 $line=implode(' ',array_map(fn($p)=>implode(',',$p),$pts)); ?>
<svg viewBox="0 0 550 185" role="img" aria-label="Aylık talep sayısı">
<?php for($k=0;$k<=4;$k++):$y=152-$k*127/4;?><path d="M39 <?=$y?> H528" stroke="#dfe8f0"/><text x="18" y="<?=$y+4?>"><?=round($k*$max/4,1)?></text><?php endfor; ?>
<polygon points="39,152 <?=$line?> <?=$x?>,152" fill="#e6f3ff"/>
<polyline points="<?=$line?>" fill="none" stroke="#096abd" stroke-width="2.8"/>
<?php foreach($pts as $j=>[$x,$y]):$r=$rows[$j];?>
<circle cx="<?=$x?>" cy="<?=$y?>" r="3.5" fill="#096abd"><title><?=$r['ay']?> · <?=$r['talep']?> talep</title></circle>
<?php if($j%max(1,ceil(count($rows)/6))===0):?><text x="<?=$x?>" y="174"><?=$r['ay']?></text><?php endif;endforeach;?></svg>
<?php elseif($i===2):
 $colors=['teslim'=>'#12877e','beklemede'=>'#d99326','reddedildi'=>'#d35c58','onaylandi'=>'#745bc8','yolda'=>'#237ace'];
 $s=0;$parts=[];foreach($rows as $r){$a=$s;$s+=100*$r['talep']/$total;$parts[]=$colors[$r['durum']]." $a% $s%";}?>
<div class="donut"><div class="ring" style="background:conic-gradient(<?=implode(',',$parts)?>)"><b><?=$total?></b></div>
<div><?php foreach($rows as $r):?><div class="legend"><i style="background:<?=$colors[$r['durum']]?>"></i><?=e(status_label($r['durum']))?> <b><?=$r['talep']?></b><span>%<?=$r['pay_pct']?></span></div><?php endforeach;?></div></div>
<?php elseif($i===3):?><div class="hist">
<?php foreach($rows as $r):?><div><b><?=$r['talep']?></b><i style="height:<?=118*$r['talep']/$max?>px"></i><?=$r['gun_araligi']?> gün</div><?php endforeach;?></div>
<?php else: $heat=[];foreach($rows as $r)$heat[$r['gun']][$r['zaman']]=$r['talep'];?>
<div class="heat"><span></span><b>Sabah</b><b>Öğleden sonra</b>
<?php foreach(['Pzt','Sal','Çar','Per','Cum','Cmt','Paz'] as $j=>$day):?><b><?=$day?></b>
<?php foreach(['Sabah','Öğleden sonra'] as $h):$c=$heat[$j+1][$h]??0;?>
<span style="background:rgba(7,89,159,<?=0.06+0.94*$c/$max?>);color:<?=$c/$max>.57?'white':'#102a43'?>"><?=$c?></span>
<?php endforeach;endforeach;?></div><?php endif;?>
</section><?php endforeach;?></div><?php endif;require __DIR__.'/layout/analiz-son.php'; ?>
