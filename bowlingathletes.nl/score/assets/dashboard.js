'use strict';
(() => {
  const canvas = document.getElementById('trend');
  if (!canvas) return;
  const data = (window.BA_TREND || []).slice();
  if (!data.length) {canvas.hidden=true;document.getElementById('noTrend').hidden=false;return;}
  function draw() {
    const bounds=canvas.getBoundingClientRect(), w=Math.max(240,bounds.width),h=235;
    const dpr=window.devicePixelRatio||1;canvas.width=Math.floor(w*dpr);canvas.height=h*dpr;
    const ctx=canvas.getContext('2d');ctx.scale(dpr,dpr);ctx.clearRect(0,0,w,h);
    const left=40,right=w-18,top=16,bottom=h-32;
    ctx.strokeStyle='#2f4055';ctx.lineWidth=1;ctx.font='12px system-ui';ctx.fillStyle='#99a9b9';
    for(let v=0;v<=300;v+=50){const y=bottom-(v/300)*(bottom-top);ctx.beginPath();ctx.moveTo(left,y);ctx.lineTo(right,y);ctx.stroke();ctx.fillText(String(v),2,y+4);}
    const pos=data.map((d,i)=>[left+(data.length===1?.5:i/(data.length-1))*(right-left),bottom-(Number(d.avg)/300)*(bottom-top)]);
    ctx.beginPath();pos.forEach(([x,y],i)=>i?ctx.lineTo(x,y):ctx.moveTo(x,y));ctx.strokeStyle='#eab54b';ctx.lineWidth=3;ctx.stroke();
    ctx.fillStyle='#eab54b';pos.forEach(([x,y])=>{ctx.beginPath();ctx.arc(x,y,3.5,0,Math.PI*2);ctx.fill();});
    ctx.fillStyle='#99a9b9';ctx.fillText(data[0].date,left,bottom+23);if(data.length>1)ctx.fillText(data[data.length-1].date,Math.max(left,right-70),bottom+23);
  }
  window.addEventListener('resize',draw);draw();
})();
