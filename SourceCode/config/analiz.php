<?php
declare(strict_types=1);
require_once __DIR__.'/data.php';
function catalog():array {
    return json_decode(file_get_contents(__DIR__.'/analiz.json'),true,512,JSON_THROW_ON_ERROR);
}
function analysis_inputs(int $no=1):array {
    $source=match($no){11=>'SELECT created_at::date d FROM iadeler',17=>'SELECT teslim_tarihi::date d FROM kargo_takip',default=>'SELECT created_at::date d FROM talepler'};
    $b=db_one("SELECT min(d) AS ilk,max(d) AS son FROM ($source) x");
    return ['bas'=>['Başlangıç','date',$b['ilk'] ?: date('Y-01-01')], 'son'=>['Bitiş','date',$b['son'] ?: date('Y-m-d')],
    'min'=>['En az teslimat','number','5'],'oran'=>['Ret eşiği (%)','number','5'],'il'=>['İl adı','text',''],
    'ara'=>['Malzeme veya model','text',''],'firma'=>['Kargo firması','text',''],'durum'=>['Durum','select','']];
}
function analysis_run(array $q,array $values):array {
    foreach($values as $k=>$v){
        if(!is_string($v)||mb_strlen($v)>64) throw new InvalidArgumentException('Geçersiz giriş.');
        if(in_array($k,['bas','son'],true)){
            $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
            if(!$dt||$dt->format('Y-m-d')!==$v||$v<'1900-01-01'||$v>'2100-12-31')
                throw new InvalidArgumentException('1900 ile 2100 arasında geçerli bir tarih seçin.');
        }
        if(in_array($k,['min','oran']) && (!ctype_digit($v)||(int)$v>($k==='oran'?100:1000000)))
            throw new InvalidArgumentException('Eşik değerini kontrol edin.');
        if($k==='durum'&&!in_array($v,['','beklemede','onaylandi','yolda','teslim','reddedildi'],true))
            throw new InvalidArgumentException('Geçersiz durum.');
    }
    if(isset($values['bas'])&&$values['bas']>$values['son']) throw new InvalidArgumentException('Başlangıç tarihi bitişten sonra olamaz.');
    db_query('BEGIN READ ONLY');
    try {
        db_query("SET LOCAL statement_timeout = '5s'");
        return db_all($q['sql'],array_values($values));
    } finally { db_query('ROLLBACK'); }
}

