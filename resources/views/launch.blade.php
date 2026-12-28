<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Bonita · Launch bonus</title><link rel="stylesheet" href="/style.css"></head>
<body class="auth"><img class="scene" src="/art/login.webp" alt=""><form class="stack" method="post">
@csrf
<img src="/brand/bonita.webp" width="125" alt="Bonita">
@if($claimed)
<h1>Launch bonus claimed</h1><p>Your one-time bonus has already been applied.</p>
@else
<h1>Welcome to Bonita</h1><button class="primary">Claim {{ $coins }} free coins</button>
@endif
<a href="/">Browse Bonita</a></form></body></html>
