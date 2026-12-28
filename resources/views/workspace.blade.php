<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/webp" href="/brand/bonita.webp"><title>@yield('title') · Bonita</title><link rel="stylesheet" href="/workspace.css?v=release3"></head>
<body>
<header><div class="container top"><a href="/" class="brand"><img src="/brand/bonita.webp" alt="Bonita" style="width:105px;height:auto"></a>
<nav>@can('admin')<a href="/admin" class="{{ request()->is('admin', 'admin/*')?'current':'' }}">Admin</a>@endcan
<a href="/creator" class="{{ request()->is('creator*')?'current':'' }}">Creator Studio</a>
<a href="/">Watch</a></nav>
<form action="/logout" method="post">@csrf<button class="link">Sign out</button></form></div></header>
<main class="container">
@if(session('notice'))<div role="status" class="notice">{{ session('notice') }}</div>@endif
@if($errors->any())<div role="alert" class="notice error">{{ $errors->first() }}</div>@endif
@yield('body')
</main>
<script>
document.querySelectorAll('input[type=file]').forEach(field=>field.addEventListener('change',()=>{
 const file=field.files[0];field.setCustomValidity(file&&file.size>Number(field.dataset.max)*1024*1024?'Choose a smaller file. Limit '+field.dataset.max+' MB.':'')
}))
document.querySelectorAll('form[enctype]').forEach(form=>form.addEventListener('submit',()=>{const btn=form.querySelector('button');btn.disabled=true;btn.textContent='Uploading…'}))
// Keep each multipart file below the PHP per-file limit.
document.querySelectorAll('form[enctype]').forEach(form=>form.addEventListener('formdata',event=>{
 const data=event.formData,file=data.get('file'),part=1024*1024
 if(data.get('action')!=='episode'||!file||file.size<=part)return
 data.delete('file')
 for(let at=0;at<file.size;at+=part)data.append('parts[]',file.slice(at,at+part),'part.bin')
}))
window.addEventListener('pageshow',event=>{if(event.persisted) location.reload()})
</script></body></html>
