import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
let source=fs.readFileSync(path.join(root,'../SupportApp/tests/overview.test.js'),'utf8');
source=source.replace("'../database/index.js'","'../../SupportApp/database/index.js'")
 .replace("import { getGlobalOverview, workStatus } from '../services/overview-service.js';",`import fs from 'node:fs';\nimport os from 'node:os';\nimport path from 'node:path';\nimport { execFileSync } from 'node:child_process';\nlet databasePath;\nfunction call(input){return JSON.parse(execFileSync(process.env.PHP_BINARY || 'php',['-d','xdebug.mode=off',${JSON.stringify(path.join(root,'tests/domain.php'))}],{input:JSON.stringify({...input,database:databasePath}),encoding:'utf8',stdio:['pipe','pipe','pipe']}));}\nfunction getGlobalOverview(db,user,filters={},at=new Date()){return call({action:'overview',user,filters,at:at.toISOString()});}\nfunction workStatus(seconds,target,future=false){return call({action:'workStatus',seconds,target,future});}`)
 .replace("import { getClientFinancials } from '../services/task-service.js';",`function getClientFinancials(db,clientId,{at,includeActivity=true}={}){return call({action:'finance',clientId,at:at?.toISOString(),includeActivity});}`)
 .replace("db = createDatabase(':memory:'); migrate(db);","databasePath=path.join(os.tmpdir(),'support-php-domain-'+Date.now()+'-'+Math.random()+'.sqlite'); db = createDatabase(databasePath); migrate(db);")
 .replace('afterEach(() => db.close());',"afterEach(() => {db.close(); for(const suffix of ['','-wal','-shm'])fs.rmSync(databasePath+suffix,{force:true});});");
const generated=path.join(root,'tests/generated-domain.test.mjs'); fs.writeFileSync(generated,source);
const child=spawn(process.execPath,['--test',generated],{stdio:'inherit',env:process.env,windowsHide:true});
child.on('exit',code=>{fs.rmSync(generated,{force:true});process.exitCode=code??1;});
