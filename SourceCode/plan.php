<?php
declare(strict_types=1);
require __DIR__.'/config/session.php';
require_admin_access($currentUser);
require __DIR__.'/config/data.php';
$activePage='plan'; $pageTitle='Stok ve tedarik'; $pageCss='analiz.css';
$desc='İl sayımlarını, stok eşiklerini ve malzeme başına güncel firma teklifini yönetin.';
$tabs=json_decode(file_get_contents(__DIR__.'/config/plan.json'),true,512,JSON_THROW_ON_ERROR);
$t=$_GET['tab']??'stoklar';
if(!is_string($t)||!isset($tabs[$t])){http_response_code(400);exit('Geçersiz bölüm.');}
[$name,$fields,$sql]=$tabs[$t]; $url='plan.php?tab='.$t;
$options=[];
foreach($fields as $key=>$spec){
    $ref=$spec[1]??'text';
    if(in_array($ref,['iller','malzemeler','tedarikciler','gruplar'],true))
        $options[$key]=array_column(db_all("SELECT id,ad FROM $ref ORDER BY ad"),'ad','id');
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(!csrf_is_valid($_POST['csrf_token']??null)) throw new InvalidArgumentException('Oturum doğrulanamadı.');
        $action=$_POST['islem']??'';
        if(!isset($sql[$action])) throw new InvalidArgumentException('Geçersiz işlem.');
        $params=[];
        if($action!=='sil')foreach($fields as $k=>$spec){
            $type=$spec[1]??'text'; $v=trim($_POST[$k]??'');
            if($v===''||mb_strlen($v)>50||isset($options[$k])&&!isset($options[$k][$v])||
               $type==='int'&&(!ctype_digit($v)||(int)$v>1000000)||
               $type==='price'&&(!preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$v)||(float)$v<=0))
                throw new InvalidArgumentException($spec[0].' alanını kontrol edin.');
            $params[]=$v;
        }
        if($action!=='ekle'){
            $id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);
            if(!$id||$id<1)throw new InvalidArgumentException('Kayıt seçin.');
            $params[]=$id;
        }
        if(pg_affected_rows(db_query($sql[$action],$params))!==1) throw new InvalidArgumentException('Kayıt artık mevcut değil.');
        flash_set('success',['ekle'=>'Kayıt eklendi.','duzenle'=>'Kayıt güncellendi.','sil'=>'Kayıt silindi.'][$action]);
    } catch(InvalidArgumentException $e){flash_set('error',$e->getMessage());}
    catch(Throwable $e){app_log_error($e,'plan');flash_set('error','İşlem yapılamadı. Tekrarlanan değerleri ve bağlı kayıtları kontrol edin.');}
    redirect_to($url);
}
$flash=flash_pull(); $edit=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
$row=$edit?db_one("SELECT * FROM $t WHERE id=$1",[$edit]):null;
$rows=db_all("SELECT * FROM $t ORDER BY id DESC");
require __DIR__.'/layout/analiz-bas.php';
?>
<div class="tabs"><?php foreach($tabs as $k=>$item):?><a class="btn <?=$k===$t?'btnPrimary':'btnDefault'?>" href="?tab=<?=$k?>"><?=e($item[0])?></a><?php endforeach;?></div>
<?php if($flash):?><p class="notice" role="<?=$flash['type']==='error'?'alert':'status'?>"><?=e($flash['message'])?></p><?php endif;?>
<div class="box">
<h2><?=e($name)?> · <?=$row?'Kaydı düzenle':'Yeni kayıt'?></h2>
<form method="post" action="<?=$url?>" class="filters" id="entry">
<?=csrf_field()?><input type="hidden" name="id" value="<?=e($row['id']??'')?>">
<?php foreach($fields as $k=>$spec): $v=$row[$k]??'';$type=$spec[1]??'text';?>
<label><?=e($spec[0])?>
<?php if(isset($options[$k])):?>
<select name="<?=$k?>" required><option value="">Seçin</option>
<?php foreach($options[$k] as $id=>$label):?><option value="<?=$id?>" <?=(string)$id===$v?'selected':''?>><?=e($label)?></option><?php endforeach;?></select>
<?php else:?><input name="<?=$k?>" value="<?=e($v)?>" required <?=$type==='text'?'maxlength="50"':($type==='price'?'type="number" min="0.01" step="0.01"':'type="number" min="0" max="1000000"')?>><?php endif;?>
</label><?php endforeach;?>
<button class="btn btnPrimary" name="islem" value="<?=$row?'duzenle':'ekle'?>"><?=$row?'Güncelle':'Ekle'?></button>
<?php if($row):?><a class="btn btnDefault" href="<?=$url?>">Vazgeç</a><?php endif;?>
</form>
<details><summary>İşlem kodları</summary><pre><?=e(implode(";\n",$sql))?></pre></details></div>
<div class="box"><h3><?=count($rows)?> kayıt</h3>
<div class="scroll"><table><thead><tr><th>No</th><?php foreach($fields as $spec):?><th><?=e($spec[0])?></th><?php endforeach;?><th>İşlemler</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=$r['id']?></td>
<?php foreach($fields as $k=>$spec):?><td><?=e($options[$k][$r[$k]]??$r[$k]??'Grupsuz')?></td><?php endforeach;?>
<td><form method="post" action="<?=$url?>" onsubmit="return confirm('Seçilen kaydı silmek istiyor musunuz?')">
<?=csrf_field()?><input type="hidden" name="id" value="<?=$r['id']?>">
<a class="btn btnLight" href="<?=$url?>&amp;id=<?=$r['id']?>">Düzenle</a>
<button class="btn btnDefault remove" name="islem" value="sil">Sil</button></form></td></tr><?php endforeach;?>
</tbody></table></div></div>
<?php require __DIR__.'/layout/analiz-son.php'; ?>
