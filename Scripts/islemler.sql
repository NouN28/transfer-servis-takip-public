-- Yönetim ekranındaki 15 sorguyu geçici veriler üzerinde sına. İşlemler geri alınır.
BEGIN;
-- M1 • Gruplar ekranında deneme satırı ekle. Yeni kimlik otomatik oluşur.
INSERT INTO gruplar(ad) VALUES('Test grubu');
-- M2 • Gruplar için yeni değeri son eklenen satıra uygula.
UPDATE gruplar SET ad='Test grubu 2' WHERE id=(SELECT max(id) FROM gruplar);
-- M3 • Gruplar test kaydını ilişkiler izin veriyorsa kaldır.
DELETE FROM gruplar WHERE id=(SELECT max(id) FROM gruplar);
-- M4 • Malzemeler ekranında deneme satırı ekle. Yeni kimlik otomatik oluşur.
INSERT INTO malzemeler(ad,grup_id) VALUES('Test ürünü',1);
-- M5 • Malzemeler için yeni değeri son eklenen satıra uygula.
UPDATE malzemeler SET ad='Test ürünü 2', grup_id=2 WHERE id=(SELECT max(id) FROM malzemeler);
-- M6 • Malzemeler test kaydını ilişkiler izin veriyorsa kaldır.
DELETE FROM malzemeler WHERE id=(SELECT max(id) FROM malzemeler);
-- M7 • İl stokları ekranında deneme satırı ekle. Yeni kimlik otomatik oluşur.
INSERT INTO stoklar(il_id,malzeme_id,mevcut,alt_sinir) VALUES(81,1,20,10);
-- M8 • İl stokları için yeni değeri son eklenen satıra uygula.
UPDATE stoklar SET il_id=81, malzeme_id=1, mevcut=5, alt_sinir=10 WHERE id=(SELECT max(id) FROM stoklar);
-- M9 • İl stokları test kaydını ilişkiler izin veriyorsa kaldır.
DELETE FROM stoklar WHERE id=(SELECT max(id) FROM stoklar);
-- M10 • Tedarikçiler ekranında deneme satırı ekle. Yeni kimlik otomatik oluşur.
INSERT INTO tedarikciler(ad,il_id) VALUES('Test firması',34);
-- M11 • Tedarikçiler için yeni değeri son eklenen satıra uygula.
UPDATE tedarikciler SET ad='Test firması 2', il_id=35 WHERE id=(SELECT max(id) FROM tedarikciler);
-- M12 • Tedarikçiler test kaydını ilişkiler izin veriyorsa kaldır.
DELETE FROM tedarikciler WHERE id=(SELECT max(id) FROM tedarikciler);
-- M13 • Teklifler ekranında deneme satırı ekle. Yeni kimlik otomatik oluşur.
INSERT INTO teklifler(firma_id,malzeme_id,fiyat) VALUES(1,11,299);
-- M14 • Teklifler için yeni değeri son eklenen satıra uygula.
UPDATE teklifler SET firma_id=1, malzeme_id=11, fiyat=310 WHERE id=(SELECT max(id) FROM teklifler);
-- M15 • Teklifler test kaydını ilişkiler izin veriyorsa kaldır.
DELETE FROM teklifler WHERE id=(SELECT max(id) FROM teklifler);
ROLLBACK;

