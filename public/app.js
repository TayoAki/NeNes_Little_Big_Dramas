const $=s=>document.querySelector(s), app=$('#app'),dlg=$('dialog'),toast=$('#toast')
const esc=s=>String(s??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#39;')
const I=n=>n?`<svg aria-hidden="true" viewBox="0 0 24 24">${icons[n]||''}</svg>`:''
const B=(label,act,cl='btn',icon='',title='')=>`<button type="button" class="${cl}" onclick="${act}" ${title?'aria-label="'+esc(title)+'" title="'+esc(title)+'"':''}>${I(icon)}${label}</button>`
const X=(icon,act,title,cl='icon')=>B('',act,cl,icon,title)
const names=['Borrowed Hearts','The Last Heiress','Under Contract','The Wedding Pact','His Dark Secret','Crown of Frost','Summer in Capri','Before We Fell','A Beautiful Lie','No Way Home','The Crimson Veil','Empire of Glass','Two of Us']
const genre=['Romance','Mystery','Romance','Romance','Thriller','Fantasy','Romance','Romance','Mystery','Thriller','Fantasy','Drama','Drama']
const plots=['A marriage of convenience. A secret worth millions. What happens when the only thing they can’t fake is falling in love?','She came home for a funeral. A letter in her father’s study changes everything.','His contract has one condition. She must forget they ever met.','An accidental wedding reunites two childhood rivals.','The stranger who saved her knows exactly who hired the driver.','An exiled queen returns to claim a throne frozen in time.','A summer job on a yacht turns into an unexpected second chance.','Two old friends find a time capsule with a promise inside.','At the perfect dinner party, every guest has something to hide.','A missing brother. A desert town. One road out.','The emperor’s new advisor wears the face of his enemy.','Two brothers have one night to save the family company.','A detective comes face to face with her double.']
const seed=()=>({catalog:names.map((name,i)=>({name,genre:genre[i],plot:plots[i],img:i?'p'+(i-1)+'.webp':'hero.webp',count:[12,24,36,18,42,30,16,22,10,26,32,24,8][i],status:'Published',free:3})),saved:[],liked:[],history:{},coins:20,bonus:10,ledger:['Welcome bonus · +10','Demo credit · +20'],grants:[],passes:[],autoplay:true,cc:true,speed:1,alerts:false,log:[],tickets:[],offers:[true,true,true,true],campaigns:[]})
// Keep the repeatable test wallet separate from an existing viewer's data.
const testMode=typeof location!=='undefined'&&/([?&])demo=1(&|$)/.test(location.search||'')
const guest=viewer.id==null
const storageKey='nenes-viewer-'+(viewer.id??'guest')
function readPreferences(key){
 try{
  const value=JSON.parse(localStorage.getItem(key))
  return value && typeof value==='object' ? value : {}
 }catch{return {}}
}
const local=readPreferences(storageKey)
let s=seed(), hero=0,filter='All',lib='Continue watching',q='',timer,sort='Featured',section='Overview',period=7
const preferences=['positions','history','saved','liked','speed','muted','fill','autoplay']
for(const k of preferences) if(k in local)s[k]=local[k]
Object.assign(s,{coins:viewer.coins,bonus:0,price:viewer.price,offers:[false,true,false,false]})
s.catalog.forEach(item=>item.status='Draft')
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
const sampleCatalog=[
 {sample:'s',name:'Sintel',genre:'Fantasy',plot:'A traveler crosses the mountains in search of a lost friend. Three clips from the Blender Foundation trailer.',img:'art/scover.webp',banner:'art/sintel.webp',durations:[16.5,12,23.71]},
 {sample:'b',name:'Big Buck Bunny',genre:'Comedy',plot:'One peaceful morning, three mischievous neighbors and a rabbit with a plan. Two clips from the Blender Foundation trailer.',img:'art/bcover.webp',banner:'art/bunny.webp',durations:[17,16]}
]
const sampleIds=sampleCatalog.map(entry=>{
 let i=cat.findIndex(x=>x.sample===entry.sample)
 if(i<0)i=cat.push({...entry,count:entry.durations.length,free:1,status:'Published'})-1
 return i
})
for(const id of sampleIds) for(const clip of viewer.grants) {
 if(clip[0]===cat[id].sample)s.grants.push(id+':'+clip[1])
}
const creatorIds=viewer.shows.map(show=>{
 const id=100+Number(show.id)
 // Positions can be reused after an editor replaces the last episode.
 const latest=s.history[id]
 if(latest && (!latest.asset || latest.asset!==show.clips[latest.e-1]?.id))delete s.history[id]
 show.clips.forEach((clip,index)=>{
  const entry=id+':'+(index+1)
  if(s.positions?.[entry]?.asset!==clip.id && s.positions)delete s.positions[entry]
 })
 cat[id]={...show,status:'Published',free:show.count}
 return id
})
const route=()=>location.hash.slice(1).split('/'),go=p=>{dlg.close();if(location.hash.replaceAll('%20',' ')==='#'+p)render();else location.hash=p}
function say(t){(dlg.open?dlg:document.body).append(toast);toast.textContent=t;toast.className='show';clearTimeout(timer);timer=setTimeout(()=>toast.className='',2600)}
function modal(title,html){dlg.className="";if(active)holdVideo();document.body.append(toast);dlg.innerHTML=`<div class="stack"><div class="between"><h2>${esc(title)}</h2>${X('X','dlg.close()','Close')}</div>${html}</div>`;if(!dlg.open)dlg.showModal();dlg.scrollTop=0}
dlg.onclick=e=>{if(e.target===dlg&&e.clientX<dlg.getBoundingClientRect().left||e.target===dlg&&e.clientX>dlg.getBoundingClientRect().right)dlg.close()}
const logo=()=>B('<span class="mark"></span>NeNe’s',"go('Home')",'logo')
function header(){
 const libraryLink=`<a href="#My%20List" class="libraryLink" aria-label="My List" title="My List">${I('Bookmark')}<span>My List</span></a>`
 if(guest)return `<header>${logo()}<div class="bar">${libraryLink}<a class="worklink" href="/login">Sign in</a></div></header>`
 return `<header>${logo()}<div class="bar">${libraryLink}${viewer.role==='viewer'?'':'<a class="worklink" href="/'+viewer.role+'">'+(viewer.role==='admin'?'Admin':'Studio')+'</a>'}<b class="gold">${balance()}</b><button form="logout" type="submit">Sign out</button></div></header>`
}
window.addEventListener('scroll',()=>document.querySelector('header')?.classList.toggle('scrolled',window.scrollY>32),{passive:true})

function spaces(){modal('Switch workspace',item('Viewer','Play',"go('Home')",'Watch short dramas')+item('Creator Studio','Clapperboard',"go('Studio')",'Manage series and earnings')+item('Operator Console','PanelsTopLeft',"go('Admin')",'Publishing, offers and customer support')+'<small>Demo workspaces share data in this browser.</small>')}
function account(){modal(s.user||'Guest viewer',item('VIP membership','Crown','vip()')+item('My profile','User',"go('Profile')")+item('Coin wallet','Coins','wallet()',balance())+item('Creator Studio','Clapperboard',"go('Studio')")+item('Operator Console','PanelsTopLeft',"go('Admin')")+item(s.user?'Sign out':'Sign in','LogIn',s.user?"s.user='';save();dlg.close();render()":"login()"))}
const balance=()=>s.coins+s.bonus+' coins',meta=i=>`<div class="meta">${esc(cat[i].genre)} <span>·</span> ${cat[i].count} episodes <span>·</span> <b>${cat[i].sample?'Sample':'Free'}</b></div>`
const mark=(i,k='saved')=>s[k].includes(i)
function toggle(i,k='saved'){s[k]=mark(i,k)?s[k].filter(x=>x!==i):[...s[k],i];save();document.querySelectorAll('.'+k+i).forEach(el=>el.innerHTML=flag(i,k));say(mark(i,k)?k==='saved'?'Saved to My List':'Liked':'Removed')}
const flag=(i,k)=>k==='liked'?I('Heart')+(mark(i,k)?'Liked':'Like'):I(mark(i)?'Check':'Plus')+(mark(i)?'Saved':'My List')
function resumeEpisode(i){
 const h=s.history[i]
 if(!h||h.done)return 1
 return Math.min(cat[i].count,h.e+(h.t>=h.duration-.25?1:0))
}
function heroView(){
 let picks=[...creatorIds.slice(0,3),...sampleIds].filter(i=>all().includes(i))
 if(!picks.length)picks=all().slice(0,5)
 if(!picks.length)return '<section class="hero">No featured series available</section>'
 hero=(hero+picks.length)%picks.length
 const i=picks[hero],c=cat[i],h=s.history[i]
 return `<section class="hero">
 <img src="${c.banner||c.img}" alt="" style="object-position:${i?'96% 25%':'75% 40%'}">
 <div class="feature">
 <div class="eyebrow"><span class="mark"></span>${c.sample?'Sample video · Episode 1 free':'Creator release · Free'}</div>
 <h1>${esc(c.name)}</h1>
 <div class="meta"><span>${esc(c.genre)}</span>${c.count} episodes · ${c.sample?Math.ceil(c.durations.reduce((n,d)=>n+d,0))+' sec':'Free'}</div>
 <p>${esc(c.plot)}</p>
 <div class="actions">${B(h&&!h.done?'Resume E'+resumeEpisode(i):guest?'Watch free':'Play episode 1','watch('+i+')','playpill solid','Play')}${X('Info','details('+i+')','Series details')}</div>
 </div>
 <div class="pager">${picks.map((id,j)=>B('<img alt="" src="'+cat[id].img+'">','slide('+j+')','mini '+(hero===j?'on':''),'',cat[id].name)).join('')}${X('ChevronRight','slide(hero+1)','Next feature')}</div></section>`
}

function slide(j){hero=j;$('.hero').outerHTML=heroView()}
function card(i,n=0,cont=false){
 const c=cat[i],h=s.history[i]
 return `<article class="card">
 <button class="playCard" aria-label="Play ${esc(c.name)}" onclick="watch(${i})">
 <span class="poster"><img loading="lazy" src="${c.img}" alt="" style="object-position:${i?50:74}% 35%">
 ${n?'<span class="rank">'+n+'</span>':''}
 ${c.sample?'<span class="tag">Video</span>':[1,4].includes(i)?'<span class="tag">Hot</span>':i>7?'<span class="tag">New</span>':''}
 <span class="quickPlay solid">${I('Play')}</span>
 ${cont?'<span class="progress" style="width:'+Math.min(100,h.t/(h.duration||20)*100)+'%"></span>':''}</span>
 </button>
 <div class="caption">${B('<strong>'+esc(c.name)+'</strong><small>'+(cont?'Resume · E'+resumeEpisode(i)+' of '+c.count:esc(c.genre)+' · '+c.count+' eps')+'</small>','details('+i+')','nameLink')+X('Info','details('+i+')','Details for '+c.name,'infoLink')}</div></article>`
}

const grid=(ids,cont=false)=>ids.length?'<div class="grid">'+ids.map(i=>card(i,0,cont)).join('')+'</div>':'<div class="panel center stack"><h3>Nothing here yet</h3>'+B('Browse all stories',"browse('All')",'primary')+'</div>'
const castTags=['CEO','Heiress','CEO','Bride','Outlaw','Royalty','Artist','Artist','Heiress','Outlaw','Royalty','CEO','Detective']
const arcs=['Contract marriage','Family secrets','Contract marriage','Second chance','Revenge','Revenge','Second chance','Second chance','Family secrets','Family secrets','Revenge','Family secrets','Family secrets']
const shelves=['New releases','Trending now','Romance','Hidden gems','Under 5 min']
let character='All',arc='All',shelf='',showFilters=false
const remaining=i=>cat[i].sample?Math.max(0,cat[i].durations.slice((s.history[i]?.e||1)-1).reduce((x,y)=>x+y,0)-(s.history[i]?.t||0)):(cat[i].count-(s.history[i]?.e||1)+1)*20-(s.history[i]?.t||0)
function collection(x){
 const ids=all()
 if(x==='Trending now')return ids.filter(i=>i>0).slice(0,10)
 if(x==='New releases')return [...ids.filter(i=>cat[i].sample),...ids.filter(i=>!cat[i].sample).reverse()]
 if(x==='Hidden gems')return ids.filter(i=>[1,5,7,8,9,12].includes(i))
 if(x==='Under 5 min')return ids.filter(i=>remaining(i)<300)
 if(x==='Romance')return ids.filter(i=>cat[i].genre===x)
 return ids
}
function rail(title,ids,rank=false,cont=false){
 if(!ids.length)return ''
 const jump=cont?"lib='Continue watching';go('My List')":"browse('"+title+"')"
 return `<section class="section"><div class="between"><h2>${title}</h2><div class="row">
 ${ids.length>6?X('ChevronLeft','shiftShelf(this,-1)','Scroll left','desktop')+X('ChevronRight','shiftShelf(this,1)','Scroll right','desktop'):''}</div></div>
 <div class="rail">${ids.map((i,j)=>card(i,rank?j+1:0,cont)).join('')}</div></section>`
}
function shiftShelf(el,dir){
 const rail=el.closest('section').querySelector('.rail')
 rail.scrollBy({left:rail.clientWidth*.9*dir,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
}
function home(){

 return heroView()+'<main class="page">'+rail('Continue watching',historyIds(),false,true)+rail('Creator releases',creatorIds)+rail('Little Big Dramas',sampleIds)+'</main>'
}
function browse(x){
 shelf=shelves.includes(x)?x:''
 character=arc=filter='All';q='';sort='Featured';showFilters=false
 go('Explore')
}

const tabs=(arr,val,fn)=>'<div class="tabs">'+arr.map((x,j)=>B(x,fn+'('+j+')','tab '+(x===val?'on':''))).join('')+'</div>'
const filters=['All','Romance','Mystery','Thriller','Fantasy','Drama','Comedy'],libs=['Continue watching','Saved','Liked','Purchased','History']
const characters=['All',...new Set(castTags)],stories=['All',...new Set(arcs)]
function changeFilter(j){filter=filters[j];render()}
function characterFilter(j){character=characters[j];render()}
function storyFilter(j){arc=stories[j];render()}
function changeLib(j){lib=libs[j];render()}
function filtered(){
 const ids=collection(shelf).filter(i=>[cat[i].name,cat[i].genre,castTags[i],arcs[i]].join(' ').toLowerCase().includes(q.trim().toLowerCase())&&(filter==='All'||cat[i].genre===filter)&&(character==='All'||castTags[i]===character)&&(arc==='All'||arcs[i]===arc))
 if(sort==='A–Z')ids.sort((a,b)=>cat[a].name.localeCompare(cat[b].name))
 if(sort==='Shortest')ids.sort((a,b)=>remaining(a)-remaining(b))
 return ids
}
function results(){
 const ids=filtered()
 return ids.length?'<p class="total">'+ids.length+' '+'series'+'</p>'+grid(ids):'<div class="center stack"><h2>No matching dramas</h2>'+B('Clear all filters',"browse('All')",'primary')+'</div>'
}
function searchBox(){browse('All');setTimeout(()=>$('#query')?.focus(),60)}
function explore(){
 return `<div class="between"><h1>${shelf||'Categories'}</h1>${B('Quick previews','previewFeed()','btn solid','Play')}</div>
 <div class="row"><input id="query" type="search" placeholder="Search titles, genres or storylines" aria-label="Search dramas" value="${esc(q)}" oninput="q=this.value;$('#results').innerHTML=results()"><select aria-label="Sort" onchange="sort=this.value;$('#results').innerHTML=results()">${['Featured','A–Z','Shortest'].map(x=>'<option '+(sort===x?'selected':'')+'>'+x+'</option>').join('')}</select></div>
 <div class="facets ${showFilters?'expanded':''}">
 <div><b>Genre</b>${tabs(filters,filter,'changeFilter')}</div>
 <div><b>Characters</b>${tabs(characters,character,'characterFilter')}</div>
 <div><b>Storyline</b>${tabs(stories,arc,'storyFilter')}</div></div>
 <div class="between">${B(showFilters?'Fewer filters':'More filters','showFilters=!showFilters;render()','mobile tab')}${B('Reset all',"browse('All')",'mut')}</div>
 <div id="results">${results()}</div>`
}

function library(){let ids=[historyIds(),s.saved,s.liked,[...new Set([...s.passes,...s.grants.map(x=>+x.split(':')[0])])],Object.keys(s.history).map(Number)][libs.indexOf(lib)];return '<h1>My List</h1>'+tabs(libs,lib,'changeLib')+(lib==='History'?B('Clear history',"confirmAction('Clear history?',clearHistory)"):'')+grid(ids.filter(i=>all().includes(i)),lib==='Continue watching')}
function clearHistory(){s.history={};s.positions={};save();dlg.close();render()}
function confirmAction(label,fn){modal(label,'<p>This change applies to this browser.</p>'+B('Confirm','','primary')+B('Cancel','dlg.close()'));dlg.querySelector('.primary').onclick=fn}
function login(cb){modal('Sign in to Vela','<p>Use a demo profile to keep your current progress and wallet on this device.</p><input id="nickname" placeholder="Display name" maxlength="32" value="Alex">'+B('Continue with demo account','','primary','User'));dlg.querySelector('.primary').onclick=()=>{s.user=$('#nickname').value.trim()||'Alex';save();dlg.close();if(cb)cb();else render()}}
function pref(key,label){return `<label class="between listItem"><span class="grow">${label}</span><input type="checkbox" ${s[key]?'checked':''} onchange="s['${key}']=this.checked;save()"></label>`}
function profile(){return `<div class="profile stack wide"><div class="row"><img class="avatar" src="p7.webp" alt=""><h2 class="grow">${esc(s.user||'Guest viewer')}</h2>${B(s.user?'Sign out':'Sign in',s.user?"s.user='';save();render()":"login()")}</div><div class="panel">${item('Switch workspace','PanelsTopLeft','spaces()','Creator Studio and Operator Console')+item('Wallet','Coins','wallet()',balance())+item('VIP membership','Crown','vip()',s.vip?'Active':'Watch without ads')+item('Rewards','Gift',"go('Rewards')")}</div><div class="panel"><h3>Preferences</h3>${pref('autoplay','Play next episode automatically')+pref('cc','Captions')+pref('alerts','New release reminders')+pref('metrics','Share usage analytics')+pref('saver','Data saver')+item('Support','LifeBuoy','help()')+item('Privacy & data','Shield','privacy()')}</div></div>`}
function privacy(){modal('Privacy & data','<p>This frontend stores demo activity in your browser. No payments, emails or notifications are sent. Signing out keeps local data. Reset to remove it.</p>'+B('Export my data','download(s)')+B('Reset demo and delete data',"confirmAction('Reset all local data?',reset)"))}
function reset(){localStorage.removeItem(storageKey);location.reload()}
function help(){modal('Contact support','<p>Send a sample ticket to your local Operator Console.</p><textarea id="issue" placeholder="Describe the issue" maxlength="400"></textarea>'+B('Create ticket','ticket()','primary'))}
function ticket(){if(!$('#issue').value.trim())return say('Enter an issue');s.tickets.unshift({text:$('#issue').value,id:Date.now()});save();dlg.close();say('Ticket created')}
function download(d){let a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(d,null,2)],{type:'application/json'}));a.download='vela-export.json';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),5000)}
function render(){let fromPlayer=!!active;stop();dlg.close();let [p,i,e]=route();p=(p||'Home').replaceAll('%20',' ');window.scrollTo(0,0);app.className=p==='Home'?'home':'';if(!['Home','play','series','My List'].includes(p))p='Home';if(p==='play'&&all().includes(+i))return player(+i,Math.min(cat[i].count,Math.max(1,parseInt(e)||1)));let fn={'Explore':explore,'My List':library,'Profile':profile,'Rewards':rewards}[p];if(!['Explore','My List','Profile','Rewards'].includes(p))fn=null;app.innerHTML=header(fn?p:'Home')+(fn?'<main class="page stack">'+fn()+'</main>':home());if((restoreBrowse||fromPlayer)&&p===previous){restoreBrowse=false;restorePosition()}if(p==='series'&&all().includes(+i))details(+i);if(['play','series'].includes(p)&&!all().includes(+i))say('Series unavailable')}
window.onhashchange=render

// Preview state is independent of episode history.
function previewFeed(j=0){
 const ids=all()
 if(!ids.length)return say('No series available')
 j=(j+ids.length)%ids.length
 const i=ids[j], c=cat[i]
 modal('Quick previews',`<div class="quick"><img src="${c.img}" alt="" style="object-position:${i?50:75}% 35%"><div class="stack"><h2>${esc(c.name)}</h2>${meta(i)}<p>${esc(c.plot)}</p><div class="actions">${B('Watch now','watch('+i+')','primary solid','Play')+B(flag(i,'saved'),'toggle('+i+')','btn saved'+i)}</div></div></div><div class="between">${X('ChevronLeft','previewFeed('+(j-1)+')','Previous preview')}<small>${j+1} of ${ids.length} · Swipe to browse</small>${X('ChevronRight','previewFeed('+(j+1)+')','Next preview')}</div>`)
 let y
 $('.quick').ontouchstart=e=>y=e.touches[0].clientY
 $('.quick').ontouchend=e=>{let d=y-e.changedTouches[0].clientY;if(Math.abs(d)>60)previewFeed(j+Math.sign(d))}
}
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
