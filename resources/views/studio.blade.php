@extends('workspace')
@section('title', $admin?'Admin':'Creator Studio')
@section('body')
<section class="hero">
<div class="kicker">{{ $admin?'ADMINISTRATION':'CREATOR STUDIO' }}</div>
<h1>{{ $admin?'Release overview':'My series' }}</h1>
<p>{{ auth()->user()->email }}</p>
<div class="actions">
@if($admin)<a class="btn hot" href="#review">Review submissions</a><a class="btn" href="/admin/pilots">Pilot performance</a><a class="btn" href="/admin/early-access">Early access</a><a class="btn" href="#members">Manage access</a>
@else<a class="btn hot" href="#new">＋ New series</a>@endif
</div></section>
<div class="metrics">
@foreach(($admin?['Accounts'=>$counts->sum(),'Creators'=>$counts['creator']??0]:['Series'=>$totals->total,'Episodes'=>$totals->episodes])+['In review'=>$totals->review??$shows->where('status','review')->count(),'Published'=>$totals->published??$shows->where('status','published')->count()] as $label=>$number)
<div><small>{{ $label }}</small><strong>{{ $number }}</strong></div>
@endforeach
</div>
@if($admin)
<section id="early-access" class="panel">
<div class="kicker">EARLY ACCESS</div>
<h2>{{ number_format($early['total']) }} {{ Str::plural('signup',$early['total']) }}</h2>
@forelse($early['ranking']->take(3) as $code => $count)
<a class="entry" href="/admin/early-access?source={{ $code }}#signups">
<span>{{ $loop->iteration }}</span><b class="grow">{{ $early['titles'][$code] }}</b>
<span>{{ number_format($count) }} {{ Str::plural('signup',$count) }}</span></a>
@empty
<p>No signups from a show yet.</p>
@endforelse
<div class="actions"><a class="link" href="/admin/early-access">View all signups and rankings →</a></div>
</section>
@endif
@if(!$admin)
<details id="new" class="panel" @if($errors->any()) open @endif>
<summary>Create a series</summary>
<form class="stack" action="/creator/series" method="post">@csrf @include('fields')<button class="hot">Create draft</button></form>
</details>
<script>function openNew(){if(location.hash==='#new'){document.querySelector('#new').open=true}}openNew();window.addEventListener('hashchange',openNew);document.querySelector('a[href="#new"]').onclick=()=>document.querySelector('#new').open=true</script>
@endif
@foreach($admin?['review'=>'Review queue','published'=>'Published','draft'=>'Drafts']:['all'=>'Your library'] as $state=>$heading)
<section id="{{ $state }}"><h2>{{ $heading }}</h2><div class="panel list">
@forelse($state==='all'?$shows:$shows->where('status',$state) as $series)
<a class="entry" href="/creator/series/{{ $series->id }}">
@if($series->cover)<img class="thumb" src="/media/{{ $series->cover }}" alt="">@else<span class="thumb placeholder">B</span>@endif
<div class="grow"><b>{{ $series->title }}</b><small>{{ $series->genre }} · {{ $series->episodes }} {{ Str::plural('episode',$series->episodes) }} @if($admin) · {{ $series->owner }} @endif</small></div>
<span class="pill {{ $series->status }}">{{ $series->feedback?'Changes requested':ucfirst($series->status) }}</span><span aria-hidden="true">›</span>
</a>
@empty
<p class="empty">{{ $admin?match($state){'review'=>'No submissions waiting for review.','published'=>'Approved creator releases will appear here.',default=>'No creator drafts.'}:'Create a draft, add your cover and episodes, then submit for review.' }}</p>
@endforelse</div></section>
@endforeach
@if(!$admin && $shows->hasPages())
<nav class="actions">@if($shows->previousPageUrl())<a class="btn" href="{{ $shows->previousPageUrl() }}">Previous</a>@endif Page {{ $shows->currentPage() }} of {{ $shows->lastPage() }} @if($shows->nextPageUrl())<a class="btn" href="{{ $shows->nextPageUrl() }}">Next</a>@endif</nav>
@endif
@if($admin)
<section id="members"><h2>Member access</h2>
<p>Grant access only after confirming the account with its owner. Removing creator access leaves published titles available.</p>
<form action="/admin#members" class="actions"><input aria-label="Search accounts" type="search" name="q" value="{{ $q }}" placeholder="Search by email"><button>Search</button>@if($q)<a href="/admin#members">Clear</a>@endif</form>
<div class="panel list">
@forelse($people as $member)
<div class="entry"><div class="grow"><b>{{ $member->email }}</b><small>{{ ucfirst($member->role) }} · Member #{{ $member->id }}</small></div>
@if($member->role!=='admin')
<form action="/admin/members/{{ $member->id }}" method="post" onsubmit="return confirm('Change creator access for member #{{ $member->id }}?')">@csrf<input type="hidden" name="role" value="{{ $member->role==='viewer'?'creator':'viewer' }}">
<button>{{ $member->role==='viewer'?'Grant creator':'Revoke creator' }}</button></form>
@endif</div>
@empty<p class="empty">No matching accounts.</p>@endforelse
</div>
<div class="actions">@if($people->previousPageUrl())<a href="{{ $people->previousPageUrl() }}#members">Previous</a>@endif
@if($people->nextPageUrl())<a href="{{ $people->nextPageUrl() }}#members">Next</a>@endif</div>
</section>
@endif
@endsection
