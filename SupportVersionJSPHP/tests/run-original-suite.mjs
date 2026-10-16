// Reuse the original HTTP regression suite against PHP, never against the delivered database.
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const source=fs.readFileSync(path.join(root,'../SupportApp/tests/supportapp.test.js'),'utf8');
const start=source.indexOf('before(async () => {');
const end=source.indexOf('\nasync function request(',start);
if(start<0||end<0)throw new Error('Original test harness changed');
const harness=`
let phpProcess;
const phpRoot=${JSON.stringify(root)};
const phpBinary=process.env.PHP_BINARY || 'php';
before(async () => {
  config.uploadPath=uploadPath; fs.mkdirSync(uploadPath,{recursive:true});
  db=initializeDatabase(databasePath);
  const sessions=path.join(uploadPath,'sessions'); fs.mkdirSync(sessions);
  const probe=createServer(); await new Promise(resolve=>probe.listen(0,'127.0.0.1',resolve));
  const port=probe.address().port; await new Promise(resolve=>probe.close(resolve));
  phpProcess=spawn(phpBinary,['-d','xdebug.mode=off','-d','upload_max_filesize=5M','-d','post_max_size=6M','-S','127.0.0.1:'+port,'-t','public','router.php'],{
    cwd:phpRoot,env:{...process.env,SUPPORT_DATABASE_PATH:databasePath,SUPPORT_UPLOAD_PATH:uploadPath,SUPPORT_SESSION_PATH:sessions,SUPPORT_LOG_PATH:path.join(uploadPath,'logs'),SUPPORT_LOGIN_LIMIT:'1000'},stdio:['ignore','ignore','pipe'],windowsHide:true
  });
  phpProcess.stderr.on('data',chunk=>{if(chunk.toString().includes('Fatal error'))process.stderr.write(chunk);});
  baseUrl='http://127.0.0.1:'+port;
  for(let i=0;i<100;i++){try{if((await fetch(baseUrl+'/api/public-settings')).ok)return;}catch{} await new Promise(r=>setTimeout(r,50));}
  throw new Error('PHP did not start');
});
after(async () => {
  if(phpProcess && phpProcess.exitCode===null){phpProcess.kill();await new Promise(r=>phpProcess.once('exit',r));}
  db?.close();
  for(const suffix of ['','-shm','-wal'])fs.rmSync(databasePath+suffix,{force:true});
  fs.rmSync(uploadPath,{recursive:true,force:true});
});
`;
let transformed=source.slice(0,start)+harness+source.slice(end);
// The legacy tests used text masquerading as PNG. Exercise real image validation instead.
for(const placeholder of ['logo','request','resolution']) transformed=transformed.replace(`new Blob(['${placeholder}'], { type: 'image/png' })`,`new Blob([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aG2kAAAAASUVORK5CYII=', 'base64')], { type: 'image/png' })`);
transformed=transformed.replaceAll("'../database/index.js'","'../../SupportApp/database/index.js'")
 .replaceAll("'../server/app.js'","'../../SupportApp/server/app.js'")
 .replaceAll("'../server/config.js'","'../../SupportApp/server/config.js'")
 .replace("import { nextContractEnd } from '../services/contract-service.js';",`import { createServer } from 'node:net';\nimport { execFileSync, spawn } from 'node:child_process';\nfunction nextContractEnd(value){return JSON.parse(execFileSync(process.env.PHP_BINARY || 'php',['-d','xdebug.mode=off',${JSON.stringify(path.join(root,'tests/domain.php'))}],{input:JSON.stringify({action:'nextEnd',value}),encoding:'utf8'}));}`);
const generated=path.join(root,'tests/generated-api.test.mjs');
transformed+='\n'+fs.readFileSync(path.join(root,'tests/security-cases.js.txt'),'utf8');
transformed+='\n'+fs.readFileSync(path.join(root,'tests/task-origin-cases.js.txt'),'utf8');
transformed+='\n'+fs.readFileSync(path.join(root,'tests/ticket-detail-cases.js.txt'),'utf8');
fs.writeFileSync(generated,transformed);
const child=spawn(process.execPath,['--test',generated],{stdio:'inherit',env:process.env,windowsHide:true});
child.on('exit',code=>{fs.rmSync(generated,{force:true});process.exitCode=code??1;});
