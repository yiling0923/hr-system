const {chromium}=require('playwright');const fs=require('fs');
const OUT='/home/user/hr-system/docs/mockup/pages/';
const MAP={'/claims':'claims.html','/benefits':'benefits.html','/payroll':'payroll.html','/payslips':'payslips.html'};
const PAGES=[
 {file:'claims.html',url:'/claims',title:'Claims'},
 {file:'benefits.html',url:'/benefits',title:'Benefits'},
 {file:'payroll.html',url:'/payroll',title:'Payroll'},
 {file:'payroll-run.html',url:'/payroll/2026-11',title:'Pay Run Nov 26',active:'/payroll'},
 {file:'payslips.html',url:'/payslips',title:'My Payslips'},
];
function clean(html){
  return html.replace(/<script[\s\S]*?<\/script>/g,'').replace(/<!--[\s\S]*?-->/g,'')
   .replace(/\s(wire:[\w.\-:]+|x-[\w:.\-]+|wire-[\w\-]+)(="[^"]*"|='[^']*')?/g,'')
   .replace(/\sonclick="[^"]*"/g,'').replace(/\sdata-livewire[\w\-]*="[^"]*"/g,'')
   .replace(/href="https?:\/\/[^\/"]+(\/[^"]*)?"/g,(m,p)=>{p=(p||'/').split('?')[0];return 'href="'+(MAP[p]||'#')+'"'});
}
(async()=>{const b=await chromium.launch();
const p=await (await b.newContext({viewport:{width:1280,height:900}})).newPage();
await p.goto('http://127.0.0.1:8001/login');await p.fill('#email','ellie@ln-worldwide.example');await p.fill('#password','password');await p.click('form button.pri');await p.waitForTimeout(1500);
for(const pg of PAGES){
  await p.goto('http://127.0.0.1:8001'+pg.url);await p.waitForTimeout(1200);
  const tabs=await p.$$eval('main .tabs a',as=>as.map(a=>a.textContent.trim().replace(/\s+\d+$/,'')));
  const states=[];
  const grab=async(name)=>states.push({name,html:clean(await p.$eval('main.main',m=>m.innerHTML))});
  if(!tabs.length){await grab('main');}
  else{for(let i=0;i<tabs.length;i++){const t=p.locator('main .tabs a').nth(i);await t.click();await p.waitForTimeout(900);await grab(tabs[i]);}}
  const side=clean(await p.$eval('aside.side',e=>e.outerHTML));
  const bar=clean(await p.$eval('header.bar',e=>e.outerHTML));
  const active=pg.active||pg.url;
  let sideHtml=side.replace(/ class="on"/g,'').replace(new RegExp('(<a href="'+(MAP[active]||'#').replace('.','\\.')+'")'),'$1 class="on"');
  const html=`<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${pg.title} · Mockup · LN HR</title><link rel="stylesheet" href="assets/hr.css"></head><body>
<div class="layout"><aside class="side">${sideHtml.replace(/^<aside[^>]*>/,'').replace(/<\/aside>$/,'')}</aside><div class="mainwrap">${bar}<main class="main" id="mock">${states[0].html}</main></div></div>
<script>
var STATES=${JSON.stringify(states.map(s=>s.html)).replace(/</g,'\\u003c')};var NAMES=${JSON.stringify(tabs.length?tabs:['main'])};
var m=document.getElementById('mock');
function show(i){m.innerHTML=STATES[i];var as=m.querySelectorAll('.tabs a');for(var k=0;k<as.length;k++){as[k].classList.toggle('on',k===i);as[k].setAttribute('data-i',k);as[k].style.cursor='pointer'}}
document.addEventListener('click',function(e){var a=e.target.closest('.tabs a');if(a&&m.contains(a)){e.preventDefault();show(+a.getAttribute('data-i'));return}
${pg.file==='payroll-run.html'?"var bk=e.target.closest('button');if(bk&&/Back To All Pay Runs/.test(bk.textContent)){location.href='payroll.html';}":''}
${pg.file==='payroll.html'?"var r=e.target.closest('tbody tr, .ibtn');if(r&&m.contains(r)&&m.querySelector('table')&&NAMES[0]==='Pay Runs'&&!m.querySelector('.tabs a.on[data-i=\"1\"]')){location.href='payroll-run.html';}":''}
});
show(0);
document.querySelectorAll('.side a').forEach(function(a){if(a.getAttribute('href')==='#')a.addEventListener('click',function(e){e.preventDefault()})});
</script></body></html>`;
  fs.writeFileSync(OUT+pg.file,html);console.log(pg.file,states.length,'states',html.length);
}
await b.close()})();
