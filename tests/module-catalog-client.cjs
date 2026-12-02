const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const listeners = {};
const search = {value:'',addEventListener:(event,fn)=>listeners[event]=fn};
const cards = [
    {dataset:{search:'Galería y animación',kind:'pro',active:'1'}},
    {dataset:{search:'Foro y comunidad',kind:'free',active:'0'}},
    {dataset:{search:'Seguridad y análisis',kind:'pro',active:'0'}}
];
const buttons=['all','free','pro','active'].map(kind=>({dataset:{moduleFilter:kind},classList:{toggle(){}},setAttribute(name,value){this[name]=value},addEventListener(event,fn){this.click=fn}}));
const empty={hidden:true};const count={textContent:''};
const document={querySelector:s=>({'[data-module-search]':search,'[data-module-empty]':empty,'[data-module-count]':count}[s]),querySelectorAll:s=>s==='[data-module-card]'?cards:buttons};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../public/assets/module-catalog.js'),'utf8'),{document});
assert.equal(count.textContent,'3 módulos');
buttons[2].click();assert.equal(count.textContent,'2 módulos');assert.equal(buttons[2]['aria-pressed'],'true');
search.value=' GALERIA ';listeners.input();assert.equal(count.textContent,'1 módulo');assert.equal(cards[0].hidden,false);
buttons[1].click();assert.equal(empty.hidden,false);assert.equal(count.textContent,'0 módulos');
search.value='';listeners.input();assert.equal(cards[1].hidden,false);
buttons[3].click();assert.equal(cards[0].hidden,false);assert.equal(cards[2].hidden,true);
buttons[0].click();assert.equal(count.textContent,'3 módulos');
console.log('OK: 11 comprobaciones de búsqueda, filtros combinados, accesibilidad y compatibilidad administrativa.');
