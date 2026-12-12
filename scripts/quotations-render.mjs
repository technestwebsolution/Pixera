import {spawn} from 'node:child_process';
import {mkdtemp,rm,writeFile,readFile} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
let raw='';for await (const chunk of process.stdin) raw+=chunk;const input=JSON.parse(raw);
const profile=await mkdtemp(join(tmpdir(),'pixera-pdf-'));
const chrome=spawn(input.chrome,['--headless','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-sync','--disable-extensions','--remote-debugging-pipe','--user-data-dir='+profile],{stdio:['ignore','ignore','ignore','pipe','pipe']});
let id=0,buffer='';const pending=new Map();
const timeout=setTimeout(()=>{chrome.kill();process.exitCode=1;},35000);
chrome.stdio[4].on('data',data=>{buffer+=data.toString();let end;while((end=buffer.indexOf('\0'))!==-1){const message=JSON.parse(buffer.slice(0,end));buffer=buffer.slice(end+1);if(message.id){const cb=pending.get(message.id);pending.delete(message.id);cb?.(message);}}});
const send=(method,params={},sessionId)=>new Promise((resolve,reject)=>{pending.set(++id,msg=>msg.error?reject(new Error('PDF rendering failed')):resolve(msg.result));chrome.stdio[3].write(JSON.stringify({id,method,params,sessionId})+'\0');});
try{
 const {targetId}=await send('Target.createTarget',{url:'about:blank'});
 const {sessionId}=await send('Target.attachToTarget',{targetId,flatten:true});const call=(m,p)=>send(m,p,sessionId);
 await call('Network.enable',{});await call('Network.setBlockedURLs',{urls:['http://*','https://*','file://*','ftp://*']});
 await call('Emulation.setScriptExecutionDisabled',{value:true});const {frameTree}=await call('Page.getFrameTree',{});
 await call('Page.setDocumentContent',{frameId:frameTree.frame.id,html:input.html});
 const result=await call('Page.printToPDF',{printBackground:true,preferCSSPageSize:true,paperWidth:8.2677,paperHeight:11.6929,marginTop:0.35,marginBottom:0.45,displayHeaderFooter:true,headerTemplate:'<span></span>',footerTemplate:'<div style="font-size:8px;text-align:center;width:100%"><span class="pageNumber"></span> / <span class="totalPages"></span></div>'});
 await writeFile(input.output,Buffer.from(result.data,'base64'));process.stdout.write('{}');
}catch{process.exitCode=1;process.stderr.write('PDF rendering failed.');}
finally{clearTimeout(timeout);chrome.kill();await new Promise(r=>chrome.once('exit',r));await rm(profile,{recursive:true,force:true});}
