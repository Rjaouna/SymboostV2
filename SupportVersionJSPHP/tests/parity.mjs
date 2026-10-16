import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { getClientFinancials } from '../../SupportApp/services/task-service.js';
import { getGlobalOverview } from '../../SupportApp/services/overview-service.js';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const require=createRequire(path.join(root,'../SupportApp/package.json'));
const Sqlite=require('better-sqlite3');
const source=new Sqlite(path.join(root,'private/database/supportapp.sqlite'),{readonly:true});
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'support-php-parity-'));
const dbPath=path.join(temp,'copy.sqlite');await source.backup(dbPath);source.close();
const db=new Sqlite(dbPath); let comparisons=0;
function call(input){return JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-d','xdebug.mode=off',path.join(root,'tests/domain.php')],{input:JSON.stringify({database:dbPath,...input}),encoding:'utf8'}));}
function compare(a,b,at='root'){
  if(typeof a==='number' && typeof b==='number'){assert.ok(Math.abs(a-b)<1e-8,`${at}: ${a} != ${b}`);return;}
  if(a && b && typeof a==='object' && typeof b==='object'){
    assert.equal(Array.isArray(a),Array.isArray(b),at);assert.deepEqual(Object.keys(a).sort(),Object.keys(b).sort(),at);
    for(const key of Object.keys(a))compare(a[key],b[key],at+'.'+key);return;
  }
  assert.deepEqual(a,b,at);
}
try {
  const clients=db.prepare('SELECT id FROM clients ORDER BY id').all();
  const userRow=db.prepare("SELECT * FROM users WHERE role='ADMIN' LIMIT 1").get();const user={id:userRow.id,name:userRow.display_name,role:'ADMIN'};
  for(const time of ['2026-10-10T08:00:00.000Z','2026-11-15T12:00:00.000Z','2027-01-01T00:00:00.000Z']) {
    for(const {id} of clients){compare(JSON.parse(JSON.stringify(getClientFinancials(db,id,{at:new Date(time)}))),call({action:'finance',clientId:id,at:time}));comparisons++;}
    for(const timeZone of ['Europe/Paris','UTC','America/New_York']){const filters={month:'2026-10',timeZone};compare(getGlobalOverview(db,user,filters,new Date(time)),call({action:'overview',user,filters,at:time}));comparisons++;}
  }
  const manifest=JSON.parse(fs.readFileSync(path.join(root,'migration-manifest.json'),'utf8'));
  // These PHP-only assets now include the requested customer-origin task filter.
  const phpChanges=new Set(['index.html','js/app.js','css/application-theme.css']);
  for(const f of manifest.publicAssets.filter(f=>!phpChanges.has(f.path))){assert.equal(crypto.createHash('sha256').update(fs.readFileSync(path.join(root,'public',f.path))).digest('hex'),f.sha256);assert.deepEqual(fs.readFileSync(path.join(root,'public',f.path)),fs.readFileSync(path.join(root,'../SupportApp/public',f.path)));}
  assert.equal(db.pragma('integrity_check',{simple:true}),'ok'); assert.deepEqual(db.pragma('foreign_key_check'),[]);
  // The historical export fingerprints are only applicable before users make new entries.
  if(process.argv.includes('--verify-migration'))for(const table of manifest.tables){const rows=JSON.stringify(db.prepare('SELECT * FROM "'+table.name+'" ORDER BY rowid').all());assert.equal(crypto.createHash('sha256').update(rows).digest('hex'),table.sha256,table.name);}
  console.log(JSON.stringify({domainComparisons:comparisons,preservedAssets:manifest.publicAssets.length-phpChanges.size,phpOnlyChangedAssets:phpChanges.size,integrity:'ok',foreignKeys:'ok'}));
} finally {db.close();assert.ok(path.resolve(temp).startsWith(path.resolve(os.tmpdir())+path.sep));fs.rmSync(temp,{recursive:true,force:true});}
