const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const code=fs.readFileSync(require('node:path').join(__dirname,'../public/assets/goldensite-carousel.js'),'utf8');
let checks=0;
function setup({reduced=false,loop='1',autoplay='1'}={}){
 const listeners=()=>({events:{},addEventListener(n,fn){this.events[n]=fn;},setAttribute(n,v){this[n]=v;}});
 const prev=listeners(),next=listeners(),play=listeners(),status={textContent:''};
 const cards=[0,300,600].map(offsetLeft=>({offsetLeft,toggleAttribute(n,v){this[n]=v;}}));
 const track=Object.assign(listeners(),{children:cards,scrollLeft:0,scrollWidth:900,clientWidth:300,scrollTo(o){this.scrollLeft=o.left;this.behavior=o.behavior;this.events.scroll?.();}});
 const controls={hidden:true,querySelector(s){return s.includes('"-1"')?prev:s.includes('"1"')?next:play;}};
 const carousel=Object.assign(listeners(),{dataset:{effect:'fade',autoplay,loop,interval:'6'},querySelector(s){return ({'.gs-carousel-track':track,'.gs-carousel-controls':controls,'[data-carousel-play]':play,'.gs-carousel-status':status})[s];}});
 const html={classList:{contains(){return false;}},dataset:{}};
 const document=Object.assign(listeners(),{documentElement:html,hidden:false,querySelectorAll(s){return s==='.gs-carousel'?[carousel]:[];}});
 const media=Object.assign(listeners(),{matches:reduced});let intersection,mutation,id=0;const timers=new Map();
 class ResizeObserver{constructor(fn){this.fn=fn;}observe(){this.fn();}}
 class IntersectionObserver{constructor(fn){intersection=fn;}observe(){this.fn?.();intersection([{isIntersecting:true}]);}}
 class MutationObserver{constructor(fn){mutation=fn;}observe(){}}
 vm.runInNewContext(code,{document,window:{IntersectionObserver},matchMedia:()=>media,ResizeObserver,IntersectionObserver,MutationObserver,requestAnimationFrame:fn=>{fn();return 0;},setTimeout:fn=>{timers.set(++id,fn);return id;},clearTimeout:key=>timers.delete(key)});
 return {prev,next,play,track,status,carousel,html,document,media,timers,visible(value){intersection([{isIntersecting:value}]);},mutation(){mutation();},step(){const [key,fn]=timers.entries().next().value||[];if(fn){timers.delete(key);fn();}}};
}
const app=setup();assert.equal(app.timers.size,1);checks++;
app.step();assert.equal(app.track.scrollLeft,300);assert.equal(app.track.behavior,'smooth');checks++;
app.step();assert.equal(app.track.scrollLeft,600);app.step();assert.equal(app.track.scrollLeft,0);checks++;
app.carousel.events.pointerenter();assert.equal(app.timers.size,0);app.carousel.events.pointerleave();assert.equal(app.timers.size,1);checks++;
app.visible(false);assert.equal(app.timers.size,0);app.visible(true);assert.equal(app.timers.size,1);checks++;
app.document.hidden=true;app.document.events.visibilitychange();assert.equal(app.timers.size,0);app.document.hidden=false;app.document.events.visibilitychange();assert.equal(app.timers.size,1);checks++;
app.next.events.click();assert.equal(app.track.scrollLeft,300);assert.equal(app.timers.size,0);assert.equal(app.status.textContent,'Tarjeta 2 de 3');checks++;
app.play.events.click();assert.equal(app.timers.size,1);checks++;
app.carousel.events.focusin({target:app.track});assert.equal(app.timers.size,0);checks++;
app.play.events.click();app.html.dataset.motion='reduce';app.mutation();assert.equal(app.timers.size,0);assert.equal(app.play.disabled,true);checks++;
const manual=setup({reduced:true});assert.equal(manual.timers.size,0);manual.next.events.click();assert.equal(manual.track.scrollLeft,300);assert.equal(manual.track.behavior,'auto');checks++;
manual.track.events.keydown({key:'End',preventDefault(){}});assert.equal(manual.track.scrollLeft,600);checks++;
manual.track.events.keydown({key:'Home',preventDefault(){}});assert.equal(manual.track.scrollLeft,0);checks++;
const stop=setup({loop:'0'});stop.step();stop.step();stop.step();assert.equal(stop.track.scrollLeft,600);assert.equal(stop.timers.size,0);assert.equal(stop.next.disabled,true);checks++;
const off=setup({autoplay:'0'});assert.equal(off.timers.size,0);off.next.events.click();assert.equal(off.track.scrollLeft,300);checks++;
console.log(`OK: ${checks} comprobaciones de navegación, pausa y reproducción sin navegador ni red.`);
