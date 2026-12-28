# İller Arası Transfer ve Servis Takip Sistemi

Veritabanı Yönetim Sistemleri dönem projesi

- [@NouN28](https://github.com/NouN28) · Transfer ve servis uygulaması, dönem sürümünün hazırlanması ve doğrulama
- [@kaansari7](https://github.com/kaansari7) · Stok açığı ve teklifsiz bütçe için otomatik kontroller

İller arası malzeme transferlerini ve arızalı cihazların servis sürecini izler. İl bazlı stok sayımlarını güncel fiyat teklifleriyle karşılaştırır. Staj uygulamasından geliştirilen bu sürümde yalnız örnek kayıtlar bulunur.

[Proje raporu](Project_Report.pdf) · [ER diyagramı](ER_Diagram.pdf) · [Tüm SQL kodları](TumKodlar.sql) · [PostgreSQL yedeği](Database.dump)

![Transferlerin beş grafikle analizi](Docs/analiz.png)

## Kurulum

PostgreSQL 16, psql ve PHP 8.3 ile sınandı. PHP için pgsql, mbstring, fileinfo, openssl ve gd eklentilerini açın. Aşağıdaki komutları proje kökünde çalıştırın. Veritabanı parolasını yalnızca yerel ortamda kullanın. Windows PowerShell için PostgreSQL bin ve PHP dizinlerinin PATH içinde olması gerekir.

1. **Veritabanını kurun.** Boş bir PostgreSQL sunucusunda veya site_donem adının boşta olduğu bir kurulumda, veritabanı oluşturma yetkili kullanıcıyla çalıştırın. Betik psql komutları içerir. Başka bir veritabanının üzerine yazmaz.

```powershell
psql -X -h 127.0.0.1 -U postgres -d postgres -v ON_ERROR_STOP=1 -f TumKodlar.sql
```

İsterseniz bunun yerine yedeği boş bir veritabanına yükleyin. İki yöntemi birlikte kullanmayın.

```powershell
createdb -h 127.0.0.1 -U postgres -E UTF8 -T template0 site_donem
pg_restore -h 127.0.0.1 -U postgres -d site_donem -O -x --exit-on-error Database.dump
```

2. **Bağlantıyı tanımlayın.** `SourceCode/config/env.example.php` dosyasını aynı dizinde `env.local.php` adıyla kopyalayın. pg_user, pg_password, pg_host, pg_port ve pg_database değerlerini yerel kurulumunuza göre düzenleyin. PGHOST, PGPORT, PGUSER, PGDATABASE ve PGPASSWORD ortam değişkenleri önceliklidir. Canlı sistemlerde uygulamaya yalnız gerekli izinleri verin.

3. **Hesapları etkinleştirin.** Her komut yalnız ilk çalıştırmada ilgili demo hesabına yerel rastgele parola üretir ve terminalde gösterir. Parolayı güvenli saklayın. SQL ve yedekte parola yoktur.

```powershell
php Scripts/hesap.php
php Scripts/hesap.php il6@example.test
```

4. **Uygulamayı açın.** Yalnız SourceCode dizinini sunun. E-posta gönderimi isteğe bağlıdır. E-posta için SourceCode içinde `composer install --no-dev` çalıştırıp yerel SMTP ayarlarını girin. Diğer ekranlar Composer olmadan çalışır.

```powershell
cd SourceCode
php -S 127.0.0.1:8080 router.php
```

[Yerel uygulama](http://127.0.0.1:8080) üzerinde yönetici olarak `yonetim@example.test` veya Ankara sorumlusu olarak `il6@example.test` ve üretilen parolayla oturum açın. Sunucuyu Ctrl+C ile durdurabilirsiniz. Haricî canlı kurulum yoktur.

## Gösterim akışı

1. Genel Bakış ekranında beş göstergeyi inceleyin. Talepler bölümünden il ve durum seçin.
2. Transfer analizi bölümünde dönemi değiştirin. Grafik başlıklarındaki SQL bağlantıları aynı tarihlerle sonuç tablosunu açar.
3. SQL sorguları bölümünde 08 numaralı il sıralamasını ve 13 numaralı stok açığını çalıştırın. 15 numaralı sorguda Ankara için 116 kayıt, xyz0000 malzemesi için sıfır kayıt beklenir.
4. Stok ve tedarik bölümünde bağımsız bir grup ekleyin, adını güncelleyin ve silin. Kablolama gibi kullanılan bir grubun silinmesi engellenir. Stok sayımları anlık girdidir. Teslim işlemi sayımı değiştirmez.
5. Raporlar ekranından hareket listesini Excel’e aktarın. İl sorumlusu hesabının yönetici sorgularına giremediğini kontrol edin.

## Veri kaynakları ve yeniden üretim

[İl listesi](Data/iller.sql) staj uygulamasının il sözlüğünden alınmıştır. [Transfer örnekleri](Data/transfer.csv) ve [servis, stok ve fiyat verileri](Scripts/yukle.sql) eğitim amacıyla oluşturuldu. Üretim verisi ve gerçek sevk fotoğrafları pakete alınmadı. [Üretici](Scripts/veri.mjs) aynı başlangıç değeriyle 1.444 girdi üretir. Dört hatalı veya tekrarlı satır [ret listesine](Data/reddedilen.csv) gider. Kabul edilen 1.440 transfer ve 180 servis fişi tek işlemde aktarılır.

Node.js 20 veya üstünde `node Scripts/veri.mjs` mevcut CSV’yi temizler ve Data/ornek.sql dosyasını yeniler. CSV’yi baştan üretmek için `node Scripts/veri.mjs --uret`, ardından tüm kurulum dosyasını derlemek için `node Scripts/birlestir.mjs` kullanılır. Bu adımlar standart kurulumda gerekmez.

## Kod ve doğrulama

- 22 tablo, üç görünüm ve tetikleyiciler [veritabanı dizininde](SourceCode/database) yer alır. [Sorgu kataloğu](SourceCode/config/analiz.json) web paneliyle SQL derleme betiğinin ortak kaynağıdır.
- [Yönetim SQL kodları](SourceCode/config/plan.json) sabit bir listeden seçilir. [15 örnek işlem](Scripts/islemler.sql) ilk kurulumda deneme kayıtlarını geri alır. PostgreSQL kimlik dizilerinde boşluklar normaldir.
- [Raporun](Project_Report.pdf) 16. sayfasında yerel ortamda yürütülen 17 testin beklenen ve gözlenen sonuçları bulunur. [Doğrulama betiği](Scripts/kontrol.php) ilk kurulumdaki analiz ve kayıt sayılarını denetler. Ayrıca geri alınan bir deneme satırıyla 13. sorgunun stok açığını (alt sınır 10, mevcut 6 → 4) ve teklifsiz malzemede bütçenin boş kaldığını doğrular. `php Scripts/kontrol.php` komutunu örnekleri değiştirmeden önce çalıştırın.
- Demo veritabanı yalnızca örnek kayıtlar içerir. Hesap parolalarını kendi kurulumunuzda üretin.

## Ekranlar

![Yönetim özeti](Docs/panel.png)
![SQL kodu ve sonuçları](Docs/sql.png)
![İl bazlı stok düzenleme](Docs/stok.png)
![Transfer listesi](Docs/talepler.png)
![Hareket raporu](Docs/rapor.png)

