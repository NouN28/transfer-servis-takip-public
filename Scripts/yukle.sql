-- D01 • Kaynak dosyayı doğrulayıp tek işlemde aktar. İkinci çalıştırma yeni kayıt eklemez.
BEGIN;
SET LOCAL TIME ZONE 'Europe/Istanbul';
DO $$ BEGIN
 IF EXISTS(SELECT 1 FROM profiles) OR EXISTS(SELECT 1 FROM malzemeler) THEN
   RAISE EXCEPTION 'Örnek veri yalnız boş şemaya yüklenir';
 END IF;
END $$;
-- D02 • Yerel parola ilk kurulumda ayrıca üretilir.
INSERT INTO profiles(ad_soyad,eposta,rol) VALUES ('Demo Yönetici','yonetim@example.test','admin');
INSERT INTO profiles(ad_soyad,eposta)
 SELECT ad||' Ekibi','il'||id||'@example.test' FROM iller WHERE id IN (34,6,35,16,7,41,42,1,55,27,38,61,26,20,33,21,45) ORDER BY id;
INSERT INTO kullanici_iller SELECT p.id,i.id FROM profiles p INNER JOIN iller i ON p.eposta='il'||i.id||'@example.test';
INSERT INTO kullanici_iller SELECT id,10 FROM profiles WHERE eposta='il35@example.test';
INSERT INTO kullanici_iller VALUES(1,34);
INSERT INTO kullanici_bildirim_ayarlari(kullanici_id) SELECT id FROM profiles;
-- D03 • İl bazında sayım ve örnek tedarik fiyatı.
INSERT INTO gruplar(ad) VALUES ('Kablolama'),('Ağ donanımı'),('Enerji'),('Saha ekipmanı');
INSERT INTO malzemeler(ad,grup_id) VALUES
 ('Fiber patch kablo',1),('ONT modem',2),('PoE anahtar',2),('SFP modül',2),('Wi-Fi erişim noktası',2),
 ('RJ45 konnektör',1),('Fiber ölçüm cihazı',4),('UPS akü',3),('Cat6 kablo',1),('Güç adaptörü',3),
 ('Etiket makinesi',4),('Optik splitter',2);
INSERT INTO tedarikciler(ad,il_id) VALUES('Demo Fiber',34),('Demo İletişim',6),('Demo Teknik',35);
INSERT INTO teklifler(firma_id,malzeme_id,fiyat)
 SELECT f.id,m.id, (ARRAY[120,1350,2400,630,1500,8,6250,780,98,225,1940,450])[m.id]*(1+((f.id*m.id+2)%7)*0.035)
 FROM tedarikciler f CROSS JOIN malzemeler m WHERE m.id<>11;
INSERT INTO stoklar(il_id,malzeme_id,mevcut,alt_sinir)
 SELECT i.id,m.id,(i.id*13+m.id*3)%24,5+m.id%8 FROM iller i CROSS JOIN malzemeler m WHERE i.id IN (34,6,35,16,41,7);
-- D04 • Ham kimlikleri doğrulanmış geçici tabloya yükle.
CREATE TEMP TABLE ham(n int PRIMARY KEY, tarih date, il smallint, mid integer, adet int, durum talep_durumu, gun int) ON COMMIT DROP;
INSERT INTO ham VALUES
/* SATIRLAR */;
-- D05 • İşlem tarihi ve teslim süresi kaynak satırından gelir.
WITH kaynak AS (
 SELECT h.*,p.id AS kisi,m.ad, tarih+time '08:15'+(n%9)*interval '1 hour' AS ts
 FROM ham h INNER JOIN profiles p ON p.eposta='il'||h.il||'@example.test'
 INNER JOIN malzemeler m ON m.id=h.mid
)
INSERT INTO talepler(talep_eden_id,talep_eden_il_id,malzeme,adet,sebep,sahip_il_id,durum,red_sebebi,sevk_foto_durumu,created_at,updated_at,teslim_tarihi)
 SELECT kisi,il,ad,adet,(ARRAY['Saha ekibi için yedek','Yeni abonelik kurulumu','Bölge stok tamamlama','Arızalı ekipman değişimi'])[1+n%4],
 CASE WHEN durum IN ('teslim','onaylandi','yolda') THEN CASE WHEN il=34 THEN 6 WHEN il=6 THEN 35 WHEN n%4=0 THEN 6 ELSE 34 END END,
 durum, CASE WHEN durum='reddedildi' THEN 'Bölge deposunda yeterli stok var' END,
 CASE WHEN durum IN ('teslim','yolda') THEN 'onaylandi' WHEN durum='reddedildi' THEN 'iptal' ELSE 'bekleniyor' END,
 ts,ts+CASE durum WHEN 'teslim' THEN gun WHEN 'yolda' THEN 2 WHEN 'beklemede' THEN 0 ELSE 1 END*interval '1 day',
 CASE WHEN durum='teslim' THEN ts+gun*interval '1 day' END
 FROM kaynak ORDER BY ts,n;
UPDATE talep_gecmisi SET yeni_durum='beklemede' WHERE aksiyon='olusturuldu';
-- D06 • Açılış tetikleyicisini izleyen karar, sevk ve teslim olayları.
INSERT INTO talep_gecmisi(talep_id,eski_durum,yeni_durum,aksiyon,yapan_id,created_at)
 SELECT id,'beklemede',CASE WHEN durum='reddedildi' THEN durum ELSE 'onaylandi' END,
 CASE WHEN durum='reddedildi' THEN 'reddedildi' ELSE 'onaylandi' END,1,created_at+interval '1 day'
 FROM talepler WHERE durum<>'beklemede';
INSERT INTO talep_gecmisi(talep_id,eski_durum,yeni_durum,aksiyon,yapan_id,created_at)
 SELECT t.id,'onaylandi','yolda','yola_cikti',p.id,t.created_at+interval '2 days' FROM talepler t
 INNER JOIN profiles p ON p.eposta='il'||t.sahip_il_id||'@example.test' WHERE t.durum IN ('teslim','yolda');
INSERT INTO talep_gecmisi(talep_id,eski_durum,yeni_durum,aksiyon,yapan_id,created_at)
 SELECT id,'yolda','teslim','teslim_alindi',talep_eden_id,teslim_tarihi FROM talepler WHERE durum='teslim';
INSERT INTO kargo_takip(kayit_turu,kayit_id,kargo_firmasi,takip_no,durum,kargoya_verilme_tarihi,teslim_tarihi,created_at,updated_at)
 SELECT 'transfer',id,CASE WHEN adet%2=0 THEN 'Demo Lojistik' ELSE 'Örnek Kargo' END,'K-'||talep_no,
 CASE WHEN durum='teslim' THEN 'teslim_edildi' ELSE 'kargoya_verildi' END,created_at+interval '2 days',teslim_tarihi,created_at+interval '2 days',updated_at
 FROM talepler WHERE durum IN ('teslim','yolda');
-- D07 • Servis fişleri. Tamamlanan cihazlar merkez stokta kalır.
WITH servis AS (
 SELECT n, (ARRAY[34,6,35,16,7,41,42,1])[1+n%8] AS il,
 timestamp '2025-01-02 10:00'+(n*7%696)*interval '1 day' AS ts FROM generate_series(1,180) n
)
INSERT INTO iadeler(il_id,olusturan_id,aciklama,durum,servis_asamasi,sevk_foto_durumu,created_at,updated_at,istanbul_teslim_tarihi,tamamlanma_tarihi)
 SELECT il,p.id,'Bölge cihaz kontrolü','teslim','tamamlandi','onaylandi',ts,ts+interval '8 days',ts+interval '3 days',ts+interval '8 days'
 FROM servis INNER JOIN profiles p ON p.eposta='il'||il||'@example.test' ORDER BY ts,n;
INSERT INTO iade_gecmisi(iade_id,eski_durum,yeni_durum,aksiyon,yapan_id,created_at)
 SELECT i.id,x.eski::talep_durumu,x.yeni::talep_durumu,x.islem,CASE WHEN x.gun IN(0,2) THEN i.olusturan_id ELSE 1 END,i.created_at+x.gun*interval '1 day'
 FROM iadeler i CROSS JOIN (VALUES(0,NULL,'beklemede','olusturuldu'),(1,'beklemede','onaylandi','onaylandi'),
 (2,'onaylandi','yolda','yola_cikti'),(3,'yolda','teslim','istanbul_teslim_aldi'),(8,'teslim','teslim','surec_tamamlandi')) x(gun,eski,yeni,islem);
WITH fis AS (SELECT *,row_number() OVER(ORDER BY iade_no)::int AS n FROM iadeler)
INSERT INTO iade_cihazlari(iade_id,sira,ad_soyad,sicil_no,departman,tarih,marka_model,seri_no,ariza_tespit_tarihi,ariza_tanimi,created_at)
 SELECT id,1,'Demo Ekip '||n,'TEST'||n,'Saha',created_at::date,(ARRAY['Modem M1','Anahtar P8','Erişim A2','Modem M2','UPS U1'])[1+n%5],
 'SN-DEMO-'||n,created_at::date-1,(ARRAY['Güç kesintisi','Bağlantı kopuyor','Açılmıyor'])[1+n%3],created_at FROM fis;
INSERT INTO cihaz_tamir_kayitlari(iade_cihaz_id,durum,ariza_tespiti,yapilan_islem,servis_sonrasi_islem,stok_tarihi,teknisyen_id,baslama_tarihi,bitis_tarihi,created_at,updated_at)
 SELECT id,'tamir_edildi',ariza_tanimi,'Bağlantı yenilendi ve yük testi yapıldı','istanbul_stok',created_at+interval '8 days',1,
 created_at+interval '3 days',created_at+interval '4 days'+substring(seri_no from 9)::int%80*interval '1 hour',
 created_at+interval '3 days',created_at+interval '8 days' FROM iade_cihazlari;
COMMIT;
