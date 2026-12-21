const $=s=>document.querySelector(s), app=$('#app'),dlg=$('dialog'),toast=$('#toast')
const esc=s=>String(s??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#39;')
const I=n=>n?`<svg aria-hidden="true" viewBox="0 0 24 24">${icons[n]||''}</svg>`:''
const B=(label,act,cl='btn',icon='',title='')=>`<button type="button" class="${cl}" onclick="${act}" ${title?'aria-label="'+esc(title)+'" title="'+esc(title)+'"':''}>${I(icon)}${label}</button>`
const X=(icon,act,title,cl='icon')=>B('',act,cl,icon,title)
// Keep The Plus One at 15 so existing links, saves and history remain valid.
const seed=()=>({catalog:new Array(15),saved:[],liked:[],history:{},positions:{},grants:[],autoplay:true,language:'auto',quality:'auto',speed:1})
const guest=viewer.id==null
const storageKey='nenes-viewer-'+(viewer.id??'guest')
function readPreferences(key){
 try{
  const value=JSON.parse(localStorage.getItem(key))
  return value && typeof value==='object' ? value : {}
 }catch{return {}}
}
const local=readPreferences(storageKey)
let s=seed(), hero=0,filter='All',lib='Continue watching',q='',timer,sort='Featured'
const preferences=['positions','history','saved','liked','speed','muted','fill','autoplay','language','quality']
for(const k of preferences) if(k in local)s[k]=local[k]
Object.assign(s,{coins:viewer.coins,bonus:0,price:viewer.price})

function save(){
 try{
  localStorage.setItem(storageKey,JSON.stringify(Object.fromEntries(preferences.map(k=>[k,s[k]]))))
  return true
 }catch{return false}
}
const cat=s.catalog,all=()=>cat.map((_,i)=>i).filter(i=>cat[i].status==='Published'&&(!cat[i].expiry||cat[i].expiry>=today())),today=()=>new Date().toISOString().slice(0,10)
// Transfer only viewing data, once, after the viewer opts in.
if(!guest && viewer.importGuest){
 const previous=readPreferences('nenes-viewer-guest')
 for(const field of ['saved','liked']){
  if(Array.isArray(previous[field]))s[field]=[...new Set([...s[field],...previous[field].filter(Number.isInteger)])]
 }
 for(const field of ['history','positions']){
  s[field]??={}
  for(const [id,entry] of Object.entries(previous[field]||{})){
   if(!/^\d+(:\d+)?$/.test(id) || !Number.isFinite(entry?.at))continue
   if(!s[field][id] || entry.at>s[field][id].at)s[field][id]=entry
  }
 }
 if(save()){
  try{localStorage.removeItem('nenes-viewer-guest')}catch{}
 }
}
const sampleCatalog=[]
const premiere=[
 ['w','The Plus One','Romance','The bride knew everyone. Except his wife.'],
 ['r','Reunion Rules','Mystery','Five friends. Six place settings. One promise to stay quiet.'],
 ['h','After Hours','Romance','A midnight text turns two sisters into suspects.'],
 ['t','The Last Toast','Drama','An inheritance, two sisters and a secret wedding.'],
 ['d','Double Life','Thriller','Her room key opens the wrong door.'],
 ['f','Family Money','Drama','Two sons are bidding for a company their mother no longer owns.'],
 ['c','Second Chances','Romance','Same beach. Same question. A different answer.']
]
for(const [sample,name,genre,plot] of premiere)sampleCatalog.push({sample,name,genre,plot,preview:true,img:sample==='w'?'/brand/wedding.webp':'/brand/'+sample+'1.webp',durations:sample==='w'?[24,24]:[24]})
const sampleIds=sampleCatalog.map(entry=>{
 let i=cat.findIndex(x=>x?.sample===entry.sample)
 if(i<0)i=cat.push({...entry,count:entry.durations.length,free:1,status:'Published'})-1
 return i
})
for(const id of sampleIds) for(const clip of viewer.grants) {
 if(clip[0]===cat[id].sample)s.grants.push(id+':'+clip[1])
}
const creatorIds=[]
let nextCatalog=viewer.next, fetching=null
function registerShow(show){
 if(cat[100+Number(show.id)])return
 const id=100+Number(show.id)
 // Positions can be reused after an editor replaces the last episode.
 const latest=s.history[id]
 if(latest && (!latest.asset || latest.asset!==show.clips[latest.e-1]?.id))delete s.history[id]
 show.clips.forEach((clip,index)=>{
  const entry=id+':'+(index+1)
  if(s.positions?.[entry]?.asset!==clip.id && s.positions)delete s.positions[entry]
 })
 cat[id]={...show,status:'Published',free:show.free??1}
 show.clips.forEach((clip,j)=>{if(viewer.grants.includes('a'+clip.id))s.grants.push(id+':'+(j+1))})
 creatorIds.push(id)
}
viewer.shows.forEach(registerShow)
function clipId(i,e){return cat[i].sample?cat[i].sample+e:'a'+cat[i].clips[e-1].id}
function restoreHistory(initial){
if(!guest && Array.isArray(viewer.history)){
 const index=new Map()
 for(const i of all())for(let e=1;e<=cat[i].count;e++)index.set(clipId(i,e),[i,e])
 if(initial&&!viewer.importGuest){s.positions={};s.history={}}
 for(const row of viewer.history){
  if(!index.has(row.clip))continue
  const [i,e]=index.get(row.clip)
  const at=Date.parse(row.updated_at.replace(' ','T')+'Z')
  const h={e,t:row.cursor_ms/1000,duration:row.duration_ms/1000,asset:cat[i].clips?.[e-1]?.id,at,watched:!!row.completed_at}
  if(!(s.positions[i+':'+e]?.at>=at))s.positions[i+':'+e]=h
  if(!(s.history[i]?.at>=at))s.history[i]=h
 }
 for(const i of all())if(s.history[i])s.history[i].done=Array.from({length:cat[i].count},(_,j)=>s.positions[i+':'+(j+1)]?.watched).every(Boolean)
}
}
restoreHistory(true)
function moreButton(){return nextCatalog?B('More creator releases','loadReleases(false)','btn moreReleases'):''}
function loadReleases(full){
 if(!nextCatalog)return
 if(!fetching)fetching=(async()=>{
  const res=await fetch('/catalog?page='+nextCatalog,{headers:{Accept:'application/json'}})
  if(!res.ok)throw Error('catalog')
  const data=await res.json()
  data.shows.forEach(registerShow)
  for(const show of data.shows)if(!filters.includes(show.genre))filters.push(show.genre)
  nextCatalog=data.next
  restoreHistory(false)
 })().finally(()=>fetching=null)
 const hash=location.hash, y=window.scrollY
 return fetching.then(()=>{
  if(hash!==location.hash||active||dlg.open)return
  if(full&&nextCatalog)return loadReleases(true)
  const restoreQuery=document.activeElement?.id==='query'
  render()
  if(restoreQuery)document.querySelector('#query')?.focus()
  window.scrollTo(0,y)
 }).catch(()=>say('Could not load releases. Please retry.'))
}
const route=()=>location.hash.slice(1).split('/'),go=p=>{dlg.close();if(location.hash.replaceAll('%20',' ')==='#'+p)render();else location.hash=p}
function say(t){(dlg.open?dlg:document.body).append(toast);toast.textContent=t;toast.className='show';clearTimeout(timer);timer=setTimeout(()=>toast.className='',2600)}
function modal(title,html){dlg.className="";if(active)holdVideo();document.body.append(toast);dlg.innerHTML=`<div class="stack"><div class="between"><h2>${esc(title)}</h2>${X('X','dlg.close()','Close')}</div>${html}</div>`;if(!dlg.open)dlg.showModal();dlg.scrollTop=0}
dlg.onclick=e=>{if(e.target===dlg&&e.clientX<dlg.getBoundingClientRect().left||e.target===dlg&&e.clientX>dlg.getBoundingClientRect().right)dlg.close()}
const logo=()=>B('<span>NeNes</span>',"go('Home')",'logo')
function header(page){
 const nav=[['Home','House'],['Explore','Compass'],['My List','Bookmark'],['Profile','User']].map(([name,icon])=>
  `<a href="#${encodeURIComponent(name)}" ${name===page?'aria-current="page"':''}>${I(icon)}${name}</a>`).join('')
 const access=guest?'<a class="worklink" href="/login">Sign in</a>':`<b class="gold">${balance()}</b>`
 return `<header>${logo()}<nav class="viewerNav" aria-label="Main">${nav}</nav><div class="bar">${X('Search','searchBox()','Search dramas')}${access}</div></header>`
}
window.addEventListener('scroll',()=>document.querySelector('header')?.classList.toggle('scrolled',window.scrollY>32),{passive:true})

const balance=()=>s.coins+s.bonus+' coins',meta=i=>`<div class="meta">${esc(cat[i].genre)} <span>·</span> ${cat[i].count} episodes <span>·</span> <b>${cat[i].preview?'Story preview':cat[i].free+' free'}</b></div>`
const mark=(i,k='saved')=>s[k].includes(i)
function toggle(i,k='saved'){s[k]=mark(i,k)?s[k].filter(x=>x!==i):[...s[k],i];save();document.querySelectorAll('.'+k+i).forEach(el=>el.innerHTML=flag(i,k));say(mark(i,k)?k==='saved'?'Saved to My List':'Liked':'Removed')}
const flag=(i,k)=>k==='liked'?I('Heart')+(mark(i,k)?'Liked':'Like'):I(mark(i)?'Check':'Plus')+(mark(i)?'Saved':'My List')
function resumeEpisode(i){
 const h=s.history[i]
 if(!h||h.done)return 1
 return Math.min(cat[i].count,h.e+(h.t>=h.duration-.25?1:0))
}
function heroView(){
 const i=sampleIds[0],c=cat[i],h=s.history[i]
 const e=resumeEpisode(i)
 const label=h&&!h.done?(openEp(i,e)?'Resume E'+e:'Unlock E'+e):'Watch free'
 return `<section class="hero premiere">
 <picture><source media="(max-width:760px)" srcset="/brand/portrait.webp?v=2"><img fetchpriority="high" src="/brand/wedding.webp" alt=""></picture>
 <div class="feature"><div class="eyebrow">Tonight’s pick</div>
 <h1><button onclick="details(${i})" aria-label="The Plus One series details">The <span>Plus One</span></button></h1>
 <p>${c.plot}</p>
 <div class="meta">Romance &nbsp; · &nbsp; 2-part preview &nbsp; · &nbsp; Episode 1 free</div>
 <div class="actions">${B(label,'watch('+i+')','playpill solid','Play')+B(flag(i),'toggle('+i+')','btn saved'+i)}</div>
 </div></section>`
}
function card(i,n=0,cont=false){
 const c=cat[i],h=s.history[i]
 return `<article class="card ${c.preview?'story':''}">
 <button class="playCard" aria-label="Play ${esc(c.name)}" onclick="watch(${i})">
 <span class="poster"><img loading="lazy" src="${c.img}" alt="" style="object-position:${i?50:74}% 35%">
 ${n?'<span class="rank">'+n+'</span>':''}
 ${c.preview?(c.sample==='w'?'<span class="storyTitle">The Plus One</span>':''):'<span class="tag">'+c.free+' free</span>'}
 <span class="quickPlay solid">${I('Play')}</span>
 ${cont?'<span class="progress" style="width:'+Math.min(100,h.t/(h.duration||20)*100)+'%"></span>':''}</span>
 </button>
 <div class="caption">${B('<strong>'+esc(c.name)+'</strong><small>'+(cont?'Resume · E'+resumeEpisode(i)+' of '+c.count:esc(c.genre)+' · '+(c.preview?'Preview':c.count+' eps'))+'</small>','details('+i+')','nameLink')+X('Info','details('+i+')','Details for '+c.name,'infoLink')}</div></article>`
}

const grid=(ids,cont=false)=>ids.length?'<div class="grid">'+ids.map(i=>card(i,0,cont)).join('')+'</div>':'<div class="panel center stack"><h3>Nothing here yet</h3>'+B('Browse all stories',"browse('All')",'primary')+'</div>'
const remaining=i=>Math.max(0,cat[i].durations.slice((s.history[i]?.e||1)-1).reduce((x,y)=>x+y,0)-(s.history[i]?.t||0))
function rail(title,ids,rank=false,cont=false){
 if(!ids.length)return ''
 return `<section class="section"><div class="between"><h2>${title}</h2><div class="row">
 ${ids.length>6?X('ChevronLeft','shiftShelf(this,-1)','Scroll left','desktop')+X('ChevronRight','shiftShelf(this,1)','Scroll right','desktop'):''}</div></div>
 <div class="rail">${ids.map((i,j)=>card(i,rank?j+1:0,cont)).join('')}</div></section>`
}
function shiftShelf(el,dir){
 const rail=el.closest('section').querySelector('.rail')
 rail.scrollBy({left:rail.clientWidth*.9*dir,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
}
function home(){

 return heroView()+'<main class="page">'+rail('Continue watching',historyIds(),false,true)+rail('NeNe’s Picks',sampleIds.slice(1))+rail('Creator releases',creatorIds)+moreButton()+'</main>'
}
function browse(){filter='All';q='';sort='Featured';go('Explore')}
const tabs=(arr,val,fn)=>'<div class="tabs">'+arr.map((x,j)=>B(esc(x),fn+'('+j+')','tab '+(x===val?'on':''))).join('')+'</div>'
const filters=['All',...new Set(all().map(i=>cat[i].genre))],libs=['Continue watching','Saved','Liked','Unlocked','History']
function changeFilter(j){filter=filters[j];render()}
function changeLib(j){lib=libs[j];render()}
function filtered(){
 const ids=[...creatorIds,...sampleIds].filter(i=>[cat[i].name,cat[i].genre,cat[i].plot].join(' ').toLowerCase().includes(q.trim().toLowerCase())&&(filter==='All'||cat[i].genre===filter))
 if(sort==='A–Z')ids.sort((a,b)=>cat[a].name.localeCompare(cat[b].name))
 if(sort==='Fewest episodes')ids.sort((a,b)=>cat[a].count-cat[b].count)
 return ids
}
function results(){
 const ids=filtered()
 return ids.length?'<p class="total">'+ids.length+' series</p>'+grid(ids):'<div class="center stack"><h2>No matching dramas</h2>'+B('Clear filters','browse()','primary')+'</div>'
}
function searchBox(){browse();setTimeout(()=>$('#query')?.focus(),100)}
function explore(){
 return `<h1>Explore</h1><div class="row discovery">
 <input id="query" type="search" placeholder="Search titles, genres or plots" aria-label="Search dramas" value="${esc(q)}" oninput="q=this.value;if(nextCatalog&&q.trim())loadReleases(true);$('#results').innerHTML=results()">
 <select aria-label="Sort" onchange="sort=this.value;$('#results').innerHTML=results()">${['Featured','A–Z','Fewest episodes'].map(x=>'<option '+(sort===x?'selected':'')+'>'+x+'</option>').join('')}</select></div>
 ${tabs(filters,filter,'changeFilter')}<div id="results" aria-live="polite">${results()}</div>${moreButton()}`
}
function library(){let ids=[historyIds(),s.saved,s.liked,[...new Set([...s.grants.map(x=>+x.split(':')[0])])],Object.keys(s.history).map(Number)][libs.indexOf(lib)];return '<h1>My List</h1>'+tabs(libs,lib,'changeLib')+(lib==='History'?B('Clear history',"confirmAction('Clear history?',clearHistory)"):'')+grid(ids.filter(i=>all().includes(i)),lib==='Continue watching')}
async function clearHistory(){
 if(!guest){
  try{if(!(await fetch('/viewing',{method:'DELETE',headers:{Accept:'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').content}})).ok)throw Error()}
  catch{return say('Could not clear account history. Try again.')}
 }
 s.history={};s.positions={};save();dlg.close();render()}
function confirmAction(label,fn){modal(label,'<p>This clears your viewing list. Aggregate viewing statistics are retained.</p>'+B('Confirm','','primary')+B('Cancel','dlg.close()'));dlg.querySelector('.primary').onclick=fn}
function pref(key,label){return `<label class="between listItem"><span class="grow">${label}</span><input type="checkbox" ${s[key]?'checked':''} onchange="s['${key}']=this.checked;save()"></label>`}
function profile(){
 const workspace=viewer.role==='admin'?'<a href="/admin">Admin console</a>':viewer.role==='creator'?'<a href="/creator">Creator Studio</a>':''
 return `<div class="profile stack wide"><h1>Profile</h1>
 <section class="panel stack">${guest?'<p>Sign in to sync playback across devices.</p><a class="primary" href="/login">Sign in</a><a href="/login?join=1">Create an account</a>':'<p>'+balance()+' · Test coins only</p>'+workspace+'<button form="logout" class="btn">Sign out</button>'}</section>
 <section class="panel stack"><h2>Playback</h2>${pref('autoplay','Autoplay unlocked episodes')}
 <p>18+ titles are ${viewer.adult?'visible':'hidden'} on this session.</p>
 <button class="btn" form="audience">${viewer.adult?'Hide adult titles':'I am 18 or older · Show adult titles'}</button></section>
 <section class="panel stack"><h2>Viewing data</h2><p>Playback progress helps measure completion and next-day returns. Guest history stays on this device. Signed-in progress syncs across devices.</p>
 ${B('Clear watch history',"confirmAction('Clear history?',clearHistory)")}</section></div>`
}
function render(){
 const [page,target]=route()
 if(nextCatalog&&(['My%20List','My List'].includes(page)||(['series','play'].includes(page)&&+target>100&&!cat[+target]))){
  stop();dlg.close();app.innerHTML=header('Home')+'<main class="page">Loading titles… '+moreButton()+'</main>'
  return loadReleases(true)
 }
 let fromPlayer=!!active;stop();dlg.close();let [p,i,e]=route();p=(p||'Home').replaceAll('%20',' ');window.scrollTo(0,0);app.className=p==='Home'?'home':'';if(!['Home','play','series','My List','Profile','Explore'].includes(p))p='Home';if(p==='play'&&all().includes(+i))return player(+i,Math.min(cat[i].count,Math.max(1,parseInt(e)||1)));let fn={'Explore':explore,'My List':library,'Profile':profile}[p];if(!['Explore','My List','Profile'].includes(p))fn=null;app.innerHTML=header(fn?p:'Home')+(fn?'<main class="page stack">'+fn()+'</main>':home());if((restoreBrowse||fromPlayer)&&p===previous){restoreBrowse=false;restorePosition()}if(p==='series'&&all().includes(+i))details(+i);if(['play','series'].includes(p)&&!all().includes(+i))say('Series unavailable')}
window.onhashchange=render

window.addEventListener('keydown',ev=>{
 if(dlg.open||!active||ev.target.matches('button,input,textarea,select'))return
 if(ev.key==='Escape'&&!document.fullscreenElement)exitPlayer()
 if(ev.key===' '){ev.preventDefault();pause(!paused)}
 if(ev.key==='ArrowDown')stepEpisode(1)
 if(ev.key==='ArrowUp')stepEpisode(-1)
})
const historyIds=()=>Object.keys(s.history).map(Number).filter(i=>all().includes(i)&&!s.history[i].done).sort((a,b)=>(s.history[b].at||0)-(s.history[a].at||0))
const item=(name,icon,act,desc='')=>B(`<span class="grow">${esc(name)}<small>${esc(desc)}</small></span>${I('ChevronRight')}`,act,'listItem',icon)

let restoreBrowse=false,lastY=0,lastShelves={}
function rememberBrowse(){
 lastY=window.scrollY||0
 lastShelves={}
 document.querySelectorAll('.section').forEach(el=>{
   lastShelves[el.querySelector('h2').textContent]=el.querySelector('.rail').scrollLeft
 })
}
function restorePosition(){
 document.querySelectorAll('.section').forEach(el=>{
   el.querySelector('.rail').scrollLeft=lastShelves[el.querySelector('h2').textContent]||0
 })
 window.scrollTo(0,lastY)
}
