// One-time local migration helper. Node is not needed to run the PHP application.
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const source=path.resolve(root,'../SupportApp');
const require=createRequire(path.join(source,'package.json'));
const Database=require('better-sqlite3');
const target=path.join(root,'private/database/supportapp.sqlite');
if (fs.existsSync(target)) throw new Error('Migration refused: the PHP database already exists. Never overwrite live data.');
const sourceDb=new Database(path.join(source,'database/supportapp.sqlite'),{readonly:true});
try {
  await sourceDb.backup(target);
  const db=new Database(target);
  try {
    db.exec('DELETE FROM sessions; PRAGMA journal_mode=DELETE;');
    if (db.pragma('integrity_check',{simple:true})!=='ok') throw new Error('SQLite integrity check failed');
    if (db.pragma('foreign_key_check').length) throw new Error('SQLite foreign key check failed');
    const tables=sourceDb.prepare("SELECT name FROM sqlite_master WHERE type='table' AND name NOT IN ('sessions','sqlite_sequence') ORDER BY name").all().map(r=>r.name);
    const tableChecks=tables.map(name=>{
      const sql=`SELECT * FROM "${name.replaceAll('"','""')}" ORDER BY rowid`;
      const expected=JSON.stringify(sourceDb.prepare(sql).all());
      const actual=JSON.stringify(db.prepare(sql).all());
      if (expected!==actual) throw new Error(`Data mismatch: ${name}`);
      return {name,rows:db.prepare(`SELECT COUNT(*) AS n FROM "${name}"`).get().n,sha256:crypto.createHash('sha256').update(actual).digest('hex')};
    });
    fs.cpSync(path.join(source,'public'),path.join(root,'public'),{recursive:true,force:false,errorOnExist:true});
    fs.cpSync(path.join(source,'uploads'),path.join(root,'private/uploads'),{recursive:true,force:false,errorOnExist:true});
    const files=[];
    function walk(dir,prefix='') { for(const entry of fs.readdirSync(dir,{withFileTypes:true})) { const name=prefix+entry.name; if(entry.isDirectory())walk(path.join(dir,entry.name),name+'/');else files.push({path:name,sha256:crypto.createHash('sha256').update(fs.readFileSync(path.join(dir,entry.name))).digest('hex')}); } }
    walk(path.join(source,'public'));
    for(const f of files)if(crypto.createHash('sha256').update(fs.readFileSync(path.join(root,'public',f.path))).digest('hex')!==f.sha256)throw new Error(`Asset mismatch: ${f.path}`);
    fs.writeFileSync(path.join(root,'migration-manifest.json'),JSON.stringify({copiedAt:new Date().toISOString(),tables:tableChecks,publicAssets:files,uploads:fs.readdirSync(path.join(source,'uploads')).length,sessionsCopied:false},null,2)+'\n');
    console.log(JSON.stringify({tables:tableChecks.map(({name,rows})=>({name,rows})),assets:files.length,uploads:fs.readdirSync(path.join(source,'uploads')).length,integrity:'ok',foreignKeys:'ok'}));
  } finally { db.close(); }
} finally { sourceDb.close(); }
