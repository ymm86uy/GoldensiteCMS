// Executes only the shipped client script against a minimal in-memory DOM adapter.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const code = fs.readFileSync(require('node:path').join(__dirname,'../public/assets/weather-time.js'),'utf8');
let checks=0;
function client(data, deny=false) {
    let calls=0, request=null, pending=Promise.resolve();
    const status={textContent:''}, time={textContent:'',dateTime:''}, zone={textContent:''};
    const button={dataset:{csrf:'fixture-csrf'},disabled:false,addEventListener(_event,fn){this.click=fn;}};
    const widget={dataset:{unit:'c',effect:'none'},querySelector(s){return ({'[data-gs-clock]':time,'[data-gs-zone]':zone,'[data-gs-weather-request]':button,'[data-gs-weather-status]':status})[s];}};
    const document={documentElement:{lang:'es'},querySelectorAll(){return [widget];},querySelector(){return null;},getElementById(){return null;}};
    vm.runInNewContext(code,{document,Intl,Date,URLSearchParams,AbortSignal,setInterval(){},navigator:{geolocation:{getCurrentPosition(ok,error){calls++;if(deny)error({code:1});else pending=ok({coords:{latitude:40.123,longitude:10.456}});}}},fetch:async(url,options)=>{request={url,...options};return {ok:true,json:async()=>data};}});
    return {button,status,widget,get calls(){return calls;},get request(){return request;},async click(){button.click();await pending;}};
}
(async()=>{
    for(const effect of ['rain','snow','storm','wind','cloud','sun','fog']){
        const app=client({temperature:18.5,condition:'Prueba de clima',effect,wind_speed:10});
        assert.equal(app.calls,0);checks++;
        await app.click();assert.equal(app.widget.dataset.effect,effect);checks++;
        assert.match(app.status.textContent,/36 km\/h/);checks++;
        assert.equal(app.button.disabled,false);checks++;
        assert.equal(app.request.url,'/weather-time/current');assert.equal(app.request.headers['X-CSRF-Token'],'fixture-csrf');assert.equal(app.request.body.get('lat'),'40.1');checks++;
    }
    const denied=client({},true);await denied.click();assert.match(denied.status.textContent,/denegado/);assert.equal(denied.request,null);assert.equal(denied.widget.dataset.effect,'none');checks++;
    const unconfigured=client({});unconfigured.button.dataset.providerReady='0';await unconfigured.click();assert.equal(unconfigured.calls,0);assert.equal(unconfigured.request,null);assert.match(unconfigured.status.textContent,/configurar el servicio/);checks++;
    const invalid=client({temperature:'bad',condition:'test',effect:'storm'});await invalid.click();assert.equal(invalid.widget.dataset.effect,'none');assert.match(invalid.status.textContent,/no está disponible/);checks++;
    const injected=client({temperature:18,condition:'<img src=x onerror=alert(1)>',effect:'"><script>'});await injected.click();assert.equal(injected.widget.dataset.effect,'none');assert.match(injected.status.textContent,/<img/);assert.equal('innerHTML' in injected.status,false);checks++;
    console.log(`OK: ${checks} comprobaciones del cliente meteorológico sin red ni ubicación real.`);
})().catch(error=>{console.error(error);process.exitCode=1;});
