(()=>{
    const notice=document.querySelector('[data-update-notice]');if(!notice)return;
    let checking=false;
    async function check(){
        if(checking||document.visibilityState==='hidden')return;checking=true;
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),12000);
        try{
            const data=new FormData();data.set('csrf_token',notice.dataset.token);data.set('action','update_status');
            const response=await fetch(notice.dataset.endpoint,{method:'POST',body:data,credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});
            if(!response.ok)return;const result=await response.json();
            if(result.available===true&&/^\d{1,6}\.\d{1,6}\.\d{1,6}$/.test(result.version)&&/^\d{1,6}\.\d{1,6}\.\d{1,6}$/.test(result.installed)){
                notice.querySelector('[data-update-notice-text]').textContent='Versión disponible '+result.version+' · Instalada '+result.installed+(result.unavailable?' · Último aviso verificado; el canal no responde ahora.':'');notice.hidden=false;
            }else notice.hidden=true;
        }catch{/* An unavailable channel must not interrupt administration. */}finally{clearTimeout(timeout);checking=false}
    }
    check();setInterval(check,300000);
})();
