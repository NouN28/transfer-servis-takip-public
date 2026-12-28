import {readFileSync,writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
process.chdir(fileURLToPath(new URL('../',import.meta.url)));
const read=f=>readFileSync(f,'utf8').replace(/\r\n/g,'\n').trim();
const parts=[`-- İller Arası Transfer ve Servis Takip Sistemi • Veritabanı Yönetim Sistemleri
-- psql -X -v ON_ERROR_STOP=1 -d postgres -f TumKodlar.sql
-- Boş bir proje veritabanı oluşturur. Aynı adlı mevcut veritabanını değiştirmez.
\\set ON_ERROR_STOP on
\\encoding UTF8
CREATE DATABASE site_donem ENCODING 'UTF8' TEMPLATE template0;
\\connect site_donem
SET TIME ZONE 'Europe/Istanbul';
-- A01 • Operasyon şeması, başvuru numaraları ve geçmiş tetikleyicileri.`,
 read('SourceCode/database/install.sql'),read('SourceCode/database/plan.sql'),
 '-- A02 • Plaka koduyla tekilleştirilmiş 81 il.',read('Data/iller.sql'),read('Data/ornek.sql'),read('Scripts/islemler.sql')];
const params={bas:"'2025-01-01'",son:"'2026-12-31'",ara:"''",il:"''",durum:"''",firma:"''",min:5,oran:5};
JSON.parse(read('SourceCode/config/analiz.json')).forEach(({title,why,tech,sql,params:keys},i)=>{
 params.son = i===16 ? "'2026-12-31'" : "'2026-11-30'";
 parts.push('-- S'+String(i+1).padStart(2,'0')+' • '+title+'\n-- Amaç: '+why+'\n-- Yöntem: '+tech+'\n'+sql.replace(/\$(\d+)/g,(_,n)=>params[keys[n-1]])+';');
});
writeFileSync('TumKodlar.sql',parts.join('\n\n')+'\n');
