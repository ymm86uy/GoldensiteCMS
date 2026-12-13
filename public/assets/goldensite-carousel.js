(() => {
    // Enhance the existing native track; without JavaScript it remains scrollable.
    for (const carousel of document.querySelectorAll('.gs-carousel')) {
        if (carousel.dataset.ready) continue;
        const track=carousel.querySelector('.gs-carousel-track'), controls=carousel.querySelector('.gs-carousel-controls');
        if (!track || !controls) continue;
        carousel.dataset.ready='1';
        const cards=Array.from(track.children), previous=controls.querySelector('[data-carousel-step="-1"]'), next=controls.querySelector('[data-carousel-step="1"]'), play=controls.querySelector('[data-carousel-play]'), status=carousel.querySelector('.gs-carousel-status');
        const media=matchMedia('(prefers-reduced-motion: reduce)');
        let current=0, frame=0, timer=0, paused=false, hovered=false, visible=false;
        const reduced=()=>media.matches||document.documentElement.classList.contains('nx-access-motion')||document.documentElement.dataset.motion==='reduce'||carousel.dataset.effect==='none';
        const maximum=()=>Math.max(0,track.scrollWidth-track.clientWidth);
        const offset=index=>cards[index].offsetLeft-cards[0].offsetLeft;
        function schedule() {
            clearTimeout(timer);
            if(play){play.disabled=reduced();play.textContent=reduced()?'Manual':paused?'Reproducir':'Pausar';play.setAttribute('aria-label',reduced()?'Movimiento reducido: reproducción manual':paused?'Iniciar reproducción automática':'Pausar reproducción automática');}
            if(carousel.dataset.autoplay!=='1'||paused||hovered||!visible||document.hidden||reduced()||maximum()<=2)return;
            const interval=Math.min(20,Math.max(4,Number(carousel.dataset.interval)||6))*1000;
            timer=setTimeout(()=>{if(track.scrollLeft>=maximum()-2&&carousel.dataset.loop!=='1'){paused=true;schedule();return;}move(1,false);},interval);
        }
        function sync() {
            frame=0;current=0;
            while(current+1<cards.length&&offset(current+1)<=track.scrollLeft+2)current++;
            cards.forEach((card,index)=>card.toggleAttribute('data-current',index===current));
            const looping=carousel.dataset.loop==='1';previous.disabled=!looping&&track.scrollLeft<=2;next.disabled=!looping&&track.scrollLeft>=maximum()-2;
            controls.hidden=maximum()<=2;
        }
        function move(direction,manual=true,target=null) {
            if(manual){paused=true;clearTimeout(timer);}
            let index=target??Math.min(cards.length-1,Math.max(0,current+direction));
            if(target===null&&carousel.dataset.loop==='1'){
                if(direction>0&&track.scrollLeft>=maximum()-2)index=0;
                if(direction<0&&track.scrollLeft<=2)index=cards.length-1;
            }
            track.scrollTo({left:Math.max(0,Math.min(maximum(),offset(index))),behavior:reduced()?'auto':'smooth'});
            if(manual&&status)status.textContent=`Tarjeta ${index+1} de ${cards.length}`;
            schedule();
        }
        previous.addEventListener('click',()=>move(-1));next.addEventListener('click',()=>move(1));
        play?.addEventListener('click',()=>{paused=!paused;schedule();});
        track.addEventListener('keydown',event=>{const keys={ArrowLeft:-1,ArrowRight:1,Home:0,End:cards.length-1};if(!(event.key in keys))return;event.preventDefault();move(keys[event.key],true,event.key==='Home'||event.key==='End'?keys[event.key]:null);});
        track.addEventListener('scroll',()=>{if(!frame)frame=requestAnimationFrame(sync);},{passive:true});
        track.addEventListener('pointerdown',()=>{paused=true;schedule();},{passive:true});
        carousel.addEventListener('pointerenter',()=>{hovered=true;schedule();});carousel.addEventListener('pointerleave',()=>{hovered=false;schedule();});
        carousel.addEventListener('focusin',event=>{if(event.target!==play){paused=true;schedule();}});
        document.addEventListener('visibilitychange',schedule);media.addEventListener('change',schedule);
        const observer=new MutationObserver(schedule);observer.observe(document.documentElement,{attributes:true,attributeFilter:['class','data-motion']});
        new ResizeObserver(()=>{sync();schedule();}).observe(track);
        if('IntersectionObserver' in window)new IntersectionObserver(entries=>{visible=entries.some(entry=>entry.isIntersecting);schedule();},{threshold:.15}).observe(carousel);
        // No visibility observer means no automatic playback; manual navigation still works.
        sync();schedule();
    }
    for(const form of document.querySelectorAll('[data-gallery-editor]')) {
        if(form.dataset.ready)continue;form.dataset.ready='1';
        const host=form.querySelector('[data-gallery-rows]'), template=form.querySelector('[data-gallery-template]'), status=form.querySelector('[data-gallery-editor-status]');
        const renumber=()=>{const rows=[...host.children];rows.forEach((row,index)=>{for(const input of row.querySelectorAll('[data-card-field]'))input.name=`cards[${index}][${input.dataset.cardField}]`;row.querySelector('[data-gallery-action="up"]').disabled=index===0;row.querySelector('[data-gallery-action="down"]').disabled=index===rows.length-1;});form.querySelector('[data-gallery-action="add"]').disabled=rows.length>=40;};
        form.addEventListener('click',event=>{
            const button=event.target.closest('[data-gallery-action]');if(!button||!form.contains(button))return;
            const action=button.dataset.galleryAction,row=button.closest('[data-gallery-row]');
            if(action==='add'&&host.children.length<40){const fragment=template.content.cloneNode(true);host.append(fragment);host.lastElementChild.querySelector('input').focus();}
            if(action==='remove'&&row){const target=row.nextElementSibling||row.previousElementSibling;row.remove();if(!host.children.length)host.append(template.content.cloneNode(true));(target||host.firstElementChild).querySelector('input').focus();}
            if(action==='up'&&row?.previousElementSibling)host.insertBefore(row,row.previousElementSibling);
            if(action==='down'&&row?.nextElementSibling)host.insertBefore(row.nextElementSibling,row);
            renumber();status.textContent='Orden de tarjetas actualizado. Guarda para aplicarlo.';
        });renumber();
    }
})();
