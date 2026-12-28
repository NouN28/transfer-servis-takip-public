// Node.js 20+, ek paket gerekmez. Satırlar sabit alanlı ve noktalı virgülle ayrılmıştır.
import {readFileSync as read, writeFileSync as write} from 'node:fs';
import {fileURLToPath} from 'node:url';
process.chdir(fileURLToPath(new URL('../',import.meta.url)));
const mal = ['Fiber patch kablo','ONT modem','PoE anahtar','SFP modül','Wi-Fi erişim noktası','RJ45 konnektör','Fiber ölçüm cihazı','UPS akü','Cat6 kablo','Güç adaptörü','Etiket makinesi','Optik splitter'];
const cities=[34,6,35,16,7,41,42,1,55,27,38,61,26,20,33,21];
const states=['beklemede','onaylandi','yolda','teslim','reddedildi'];
let seed=24531;
function rand(n){seed=(Math.imul(1664525,seed)+1013904223)>>>0;return Math.floor(seed/4294967296*n)}
const header='no;tarih;il;malzeme;adet;durum;gun';
if(process.argv.includes('--uret')){
 const lines=[header];
 for(let n=1;n<=1440;n++){
   let day=rand(699);
   const date=new Date(Date.UTC(2025,0,1+day)).toISOString().slice(0,10);
   const city=cities[Math.floor((rand(10000)/10000)**1.32*cities.length)];
   const m=rand(mal.length);
   const pct=rand(100);
   const s=day<664?(pct<90?3:4):(pct<32?0:pct<59?1:pct<78?2:pct<94?3:4);
   lines.push([n,date,city,mal[m],1+rand([24,7,5,10,4,95,2,4,24,9,2,8][m]),states[s],3+rand(7)].join(';'));
 }
 lines.push(lines[7], '1441;2026-02-30;6;ONT modem;3;teslim;6','1442;2026-11-01;34;;2;teslim;7','1443;2026-09-20;6;UPS akü;-1;teslim;4');
 write('Data/transfer.csv',lines.join('\n')+'\n');
}
const lines=read('Data/transfer.csv','utf8').trim().split(/\r?\n/);
if(lines.shift()!==header) throw Error('Başlık uyuşmuyor');
const seen=new Set(), records=[], errors=['satir;neden'];
const int=(s,min,max)=>/^\d{1,7}$/.test(s)&&+s>=min&&+s<=max;
lines.forEach((line,i)=>{
 const fields=line.split(';').map(x=>x.trim().normalize('NFC'));
 const [n,d,c,m,q,s,g]=fields;
 const invalid=fields.length!==7||fields.includes('')?'eksik / fazladan alan':
 !int(n,1,999999)||!cities.includes(+c)||!mal.includes(m)||!states.includes(s)?'tanımsız anahtar':
 !/^202[56]-\d\d-\d\d$/.test(d)||!Number.isFinite(Date.parse(d))||new Date(d).toISOString().slice(0,10)!==d||d>'2026-11-30'?'tarih':
 !int(q,1,100000)||!int(g,3,10)?'aralık':seen.has(+n)?'tekrar':'';
 if(invalid){errors.push([i+2,invalid].join(';'));return}
 seen.add(+n);
 records.push('('+[+n,"'"+d+"'",+c,1+mal.indexOf(m),+q,"'"+s+"'",+g].join(',')+')');
});
write('Data/reddedilen.csv',errors.join('\n')+'\n');
if(!records.length) throw Error('Geçerli kayıt bulunamadı');
const data=read('Scripts/yukle.sql','utf8').replace('/* SATIRLAR */',records.join(',\n'));
write('Data/ornek.sql',data);
console.log(records.length,'kabul,',errors.length-1,'ret');
