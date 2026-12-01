'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const code=fs.readFileSync(path.join(__dirname,'../public/assets/admin/update-notice.js'),'utf8');let checks=0;
async function scenario(result,hidden=false,ok=true){
 const text={textContent:''},notice={hidden:true,dataset:{token:'fixture-csrf',endpoint:'/oficina_central/backups'},querySelector:()=>text};let request=null;
 class Data{constructor(){this.fields={}}set(key,value){this.fields[key]=value}}
 vm.runInNewContext(code,{document:{visibilityState:hidden?'hidden':'visible',querySelector:()=>notice},FormData:Data,AbortController,setTimeout:()=>1,clearTimeout(){},setInterval(){},fetch:async(url,options)=>{request={url,options};return{ok,json:async()=>result}}});
 await new Promise(resolve=>setImmediate(resolve));return{notice,text,request};
}
function check(value,label){checks++;assert.ok(value,label)}
(async()=>{
 const available=await scenario({available:true,installed:'1.0.47',version:'1.0.48'});
 check(!available.notice.hidden&&available.text.textContent.includes('1.0.48'),'Anuncia la versión disponible sin instalarla');
 check(available.request.url==='/oficina_central/backups'&&available.request.options.body.fields.action==='update_status'&&available.request.options.body.fields.csrf_token==='fixture-csrf','Respeta el alias administrativo y CSRF');
 check((await scenario({available:false})).notice.hidden,'No anuncia una oferta inexistente');
 check((await scenario({available:true,installed:'1.0.47',version:'<img src=x>'})).notice.hidden,'Rechaza marcado en la versión');
 check((await scenario({},false,false)).notice.hidden,'Una respuesta fallida no interrumpe el panel');
 check((await scenario({},true)).request===null,'No consulta desde una pestaña oculta');
 console.log(`OK: ${checks} comprobaciones del aviso visual de actualización.`);
})().catch(error=>{console.error(error);process.exitCode=1});
