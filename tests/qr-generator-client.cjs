const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
// Exercise the existing encoder without a network, canvas export or downloaded artifacts.
class Element {
  constructor(){this.children=[];this.attributes={};}
  setAttribute(k,v){this.attributes[k]=v;}
  setAttributeNS(ns,k,v){this.setAttribute(k,v);}
  appendChild(child){this.children.push(child);}
  hasChildNodes(){return this.children.length>0;}
  get lastChild(){return this.children.at(-1);}
  removeChild(child){this.children.splice(this.children.indexOf(child),1);}
}
const context={TextEncoder,navigator:{userAgent:'Local QA'},document:{documentElement:{tagName:'svg'},createElementNS(){return new Element();}}};
vm.createContext(context);vm.runInContext(fs.readFileSync(path.join(__dirname,'../public/js/qrcode.min.js'),'utf8'),context);
let checks=0;
for(const text of ['https://example.test/niñez?mensaje=Hola%20Uruguay','Hola 🌍','日本語とEspañol','https://example.test/plain','a'.repeat(1000)]){
  const target=new Element(),qr=new context.QRCode(target,{text,correctLevel:context.QRCode.CorrectLevel.H});
  const bytes=Array.from(new TextEncoder().encode(text));if(bytes.length!==text.length)bytes.unshift(239,187,191);
  assert.deepEqual(Array.from(qr._oQRCode.dataList[0].parsedData),bytes);checks++;
  assert.ok(target.children[0].attributes.viewBox);checks++;
}
assert.throws(()=>new context.QRCode(new Element(),{text:'a'.repeat(2000),correctLevel:context.QRCode.CorrectLevel.H}),/Too long data/);checks++;
console.log(`OK: ${checks} comprobaciones QR: bytes UTF-8, emoji, matriz y exceso de capacidad.`);
