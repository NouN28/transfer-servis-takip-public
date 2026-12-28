-- P01 • Talep ve tedarik planı. Boş kurulumda install.sql sonrasında bir kez çalışır.
BEGIN;
SET search_path = public;
CREATE TABLE gruplar (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 ad varchar(50) NOT NULL UNIQUE CHECK (btrim(ad)<>'')
);
CREATE TABLE malzemeler (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 ad varchar(50) NOT NULL UNIQUE CHECK (btrim(ad)<>''),
 grup_id integer REFERENCES gruplar(id)
);
CREATE TABLE stoklar (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 il_id smallint NOT NULL REFERENCES iller(id),
 malzeme_id integer NOT NULL REFERENCES malzemeler(id),
 mevcut integer NOT NULL DEFAULT 0 CHECK(mevcut BETWEEN 0 AND 1000000),
 alt_sinir integer NOT NULL CHECK(alt_sinir BETWEEN 0 AND 1000000),
 UNIQUE (il_id,malzeme_id)
);
CREATE TABLE tedarikciler (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 ad varchar(50) NOT NULL UNIQUE CHECK (btrim(ad)<>''),
 il_id smallint NOT NULL REFERENCES iller(id)
);
CREATE TABLE teklifler (
 id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 firma_id integer NOT NULL REFERENCES tedarikciler(id),
 malzeme_id integer NOT NULL REFERENCES malzemeler(id),
 fiyat numeric(12,2) NOT NULL CHECK(fiyat>0 AND fiyat<10000000000),
 UNIQUE(firma_id,malzeme_id)
);
-- P02 • Eski form serbest ad kabul eder. Yeni adı sınıflandırmak üzere kataloğa alır.
CREATE FUNCTION katalog_esle() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 NEW.malzeme := btrim(NEW.malzeme);
 INSERT INTO public.malzemeler(ad) VALUES(NEW.malzeme) ON CONFLICT(ad) DO NOTHING;
 RETURN NEW;
END $$;
CREATE TRIGGER malzeme_kaydi BEFORE INSERT OR UPDATE OF malzeme ON talepler
 FOR EACH ROW EXECUTE FUNCTION katalog_esle();
ALTER TABLE talepler ADD FOREIGN KEY (malzeme) REFERENCES malzemeler(ad) ON UPDATE CASCADE,
 ADD CHECK(sahip_il_id IS NULL OR sahip_il_id<>talep_eden_il_id),
 ADD CHECK(adet<=100000 AND btrim(sebep)<>''),
 ADD CHECK(teslim_tarihi IS NULL OR teslim_tarihi>=created_at);
CREATE UNIQUE INDEX eposta_tekil ON profiles(lower(eposta));
-- P03 • Tür ve UUID çiftini iki ayrı yabancı anahtarla doğrula.
ALTER TABLE kargo_takip
 ADD COLUMN talep_ref uuid GENERATED ALWAYS AS (CASE WHEN kayit_turu='transfer' THEN kayit_id END) STORED REFERENCES talepler(id),
 ADD COLUMN iade_ref uuid GENERATED ALWAYS AS (CASE WHEN kayit_turu='ariza' THEN kayit_id END) STORED REFERENCES iadeler(id);
ALTER TABLE sevk_fotograflari
 ADD COLUMN talep_ref uuid GENERATED ALWAYS AS (CASE WHEN kayit_turu='transfer' THEN kayit_id END) STORED REFERENCES talepler(id),
 ADD COLUMN iade_ref uuid GENERATED ALWAYS AS (CASE WHEN kayit_turu<>'transfer' THEN kayit_id END) STORED REFERENCES iadeler(id);
-- V01 • Şehir ve kategori adlarını her raporda aynı biçimde çöz.
CREATE VIEW v_transfer AS
 SELECT t.*, i.ad AS il, s.ad AS kaynak, p.ad_soyad AS sorumlu,
        coalesce(g.ad,'Sınıflandırılmamış') AS grup
 FROM talepler t INNER JOIN iller i ON i.id=t.talep_eden_il_id
 INNER JOIN profiles p ON p.id=t.talep_eden_id
 INNER JOIN malzemeler m ON m.ad=t.malzeme
 LEFT JOIN gruplar g ON g.id=m.grup_id LEFT JOIN iller s ON s.id=t.sahip_il_id;
-- V02 • Tamir kaydı henüz açılmamış cihazlar da iş yüküne girer.
CREATE VIEW v_servis AS
 SELECT d.id, i.iade_no, i.created_at, l.ad AS il, d.marka_model, d.ariza_tanimi,
        c.durum, c.bitis_tarihi, c.baslama_tarihi
 FROM iadeler i INNER JOIN iller l ON l.id=i.il_id
 INNER JOIN iade_cihazlari d ON d.iade_id=i.id
 LEFT JOIN cihaz_tamir_kayitlari c ON c.iade_cihaz_id=d.id;
-- V03 • Stok sayımından doğan açıklar, teklif yoksa da görünür.
CREATE VIEW v_stok AS
 SELECT l.ad AS il, m.ad AS malzeme, s.mevcut, s.alt_sinir,
        greatest(s.alt_sinir-s.mevcut,0) AS eksik,
        (SELECT min(t.fiyat) FROM teklifler t WHERE t.malzeme_id=m.id) AS en_uygun
 FROM stoklar s INNER JOIN iller l ON l.id=s.il_id
 INNER JOIN malzemeler m ON m.id=s.malzeme_id;
COMMIT;
