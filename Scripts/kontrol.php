<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../SourceCode/config/analiz.php';
$expected=[10,23,5,4,14,754,1,48,16,4,5,13,22,4,1440,28,2];
$bad=0;
foreach(catalog() as $i=>$q){
    $inputs=analysis_inputs($i+1);
    $values=[];
    foreach($q['params'] as $k)$values[$k]=$inputs[$k][2];
    $n=count(analysis_run($q,$values));
    $pass=$n===$expected[$i];
    printf("%02d  %s  %d / %d  %s\n",$i+1,$pass?'OK':'FARK',$n,$expected[$i],$q['title']);
    if(!$pass)$bad++;
}
foreach(['talepler'=>1440,'iadeler'=>180,'talep_gecmisi'=>5364,'iade_gecmisi'=>900,'kargo_takip'=>1265] as $table=>$number){
    $n=(int)db_value("SELECT count(*) FROM $table");
    if($n!==$number)$bad++;
    echo "$table $n / $number\n";
}
// Stok açığı: alt sınır 10, mevcut 6 iken açık 4 olmalı; teklif yoksa bütçe boş kalmalı.
// Deneme satırı bir işlem içinde eklenir ve sonda geri alınır, veritabanı değişmez.
$m=db_one('SELECT id,ad FROM malzemeler m WHERE NOT EXISTS(SELECT 1 FROM teklifler t WHERE t.malzeme_id=m.id) ORDER BY id LIMIT 1');
$row=null;
if($m){
    $sql=array_values(array_filter(catalog(),fn($q)=>$q['title']==='Stok açığı ve bütçe'))[0]['sql'];
    db_query('BEGIN');
    try{
        $il=db_one('SELECT id,ad FROM iller i WHERE NOT EXISTS(SELECT 1 FROM stoklar s WHERE s.il_id=i.id AND s.malzeme_id=$1) ORDER BY id LIMIT 1',[$m['id']]);
        if($il){
            db_query('INSERT INTO stoklar(il_id,malzeme_id,mevcut,alt_sinir) VALUES($1,$2,6,10)',[$il['id'],$m['id']]);
            foreach(db_all($sql,[$il['ad']]) as $r)
                if($r['il']===$il['ad']&&$r['malzeme']===$m['ad'])$row=$r;
        }
    } finally { db_query('ROLLBACK'); }
}
$acik=$row?(int)$row['eksik']:null;
$pass=$acik===4;
printf("stok açığı  %s  %s / 4\n",$pass?'OK':'FARK',$acik??'yok');
if(!$pass)$bad++;
$pass=$row!==null&&$row['butce_tl']===null&&$row['karar']==='Teklif iste';
printf("teklifsiz bütçe  %s  %s\n",$pass?'OK':'FARK',$row?($row['butce_tl']??'boş'):'satır yok');
if(!$pass)$bad++;
exit($bad?1:0);

