<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" type="image/webp" href="/brand/bonita.webp"><title>Bonita</title><link rel="stylesheet" href="/style.css?v=release6"><link rel="stylesheet" href="/brand/viewer.css?v=early1"></head>
<body><form hidden id="logout" action="/logout" method="post">@csrf</form>
<form id="audience" hidden action="/audience" method="post">@csrf<input name="adult" value="{{ session('adult') ? 0 : 1 }}"></form>
<div id="app"></div><dialog></dialog><div id="toast" role="status"></div>
<script>const viewer = {{ Js::from(['early'=>config('viewer.early_access'),'bonus'=>config('viewer.launch_bonus'),'shareUrl'=>config('viewer.share_url'),'history'=>$history,'adult'=>session('adult',false),'price'=>$price,'importGuest'=>$importGuest,'id'=>$user?->id,'coins'=>$user?->coins,'grants'=>$grants,'role'=>$user?->role,'shows'=>$shows,'next'=>$next]) }};</script>
<script src="/icons.js"></script><script src="/app.js?v=pilot1"></script><script src="/stream-player.js?v=release3"></script><script src="/player.js?v=pilot1"></script>
<script>render();window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()})</script></body></html>
