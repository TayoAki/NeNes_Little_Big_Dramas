<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>NeNe’s Little Big Dramas</title><link rel="stylesheet" href="/style.css?v=viewer2"></head>
<body><form hidden id="logout" action="/logout" method="post">@csrf</form>
<div id="app"></div><dialog></dialog><div id="toast" role="status"></div>
<script>const viewer = {{ Js::from(['price'=>$price,'importGuest'=>$importGuest,'id'=>$user?->id,'coins'=>$user?->coins,'grants'=>$grants,'role'=>$user?->role,'shows'=>$shows]) }};</script>
<script src="/icons.js"></script><script src="/app.js?v=viewer2"></script><script src="/stream-player.js"></script><script src="/player.js?v=viewer2"></script>
<script>render();window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()})</script></body></html>
