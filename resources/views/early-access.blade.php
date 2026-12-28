@extends('workspace')
@section('title', 'Early access')
@section('body')
<style>
.reportRow{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1.4fr) minmax(0,1fr);gap:14px}
.reportRow>*{min-width:0}
.ranked{display:grid;grid-template-columns:28px minmax(0,1fr) auto;gap:10px}
.ranked progress{display:block;width:100%;height:7px;margin-top:6px;accent-color:#ff5379}
.ranked span:last-child{text-align:right}
@media(max-width:700px){.reportRow{grid-template-columns:minmax(0,1fr) auto}.reportRow>div:first-child{grid-column:1/-1}.actions input[type=email]{flex-basis:100%}}
</style>
<a class="link" href="/admin#early-access">← Release overview</a>
<h1>Early access</h1>
<a class="link" href="/admin/pilots?days={{ $days }}">Compare pilot views, finishes and signup rates →</a>
<nav class="actions" aria-label="Reporting period">
@foreach([0=>'All time',7=>'Last 7 days',30=>'Last 30 days'] as $period=>$label)
<a class="btn {{ $days===$period?'hot':'' }}" href="/admin/early-access?days={{ $period }}" @if($days===$period) aria-current="true" @endif>{{ $label }}</a>
@endforeach
</nav>
<div class="metrics">
@foreach(['Unique signups'=>$total,'From shows'=>$ranking->sum(),'General signups'=>$general,'Shows with signups'=>$ranking->count()] as $label=>$value)
<div><small>{{ $label }}</small><strong>{{ number_format($value) }}</strong></div>
@endforeach
</div>
<section>
<h2>Top shows by signup</h2>
<p>Each email counts once, under the first signup source. Percentages use all signups in this period. Select a show to see its viewers.</p>
<div class="panel list">
@forelse($ranking as $code=>$count)
<a class="entry ranked" href="/admin/early-access?days={{ $days }}&amp;source={{ $code }}#signups">
<span>{{ $loop->iteration }}</span>
<div><b>{{ $titles[$code] }}</b>@if(str_starts_with($code,'a')) <small>Series #{{ substr($code,1) }}</small>@endif
<progress aria-label="{{ $titles[$code] }} share of signups" value="{{ $count }}" max="{{ $total }}"></progress></div>
<span><b>{{ number_format($count) }}</b><small>{{ number_format(100*$count/$total,1) }}%</small></span></a>
@empty
<p class="empty">No show signups in this period.</p>
@endforelse
</div>
@if($unknown)<p>{{ number_format($unknown) }} signups have an unavailable source and are excluded from the ranking.</p>@endif
</section>
<section id="signups">
<h2>Signups · {{ number_format($entries->total()) }}</h2>
<form method="get" action="/admin/early-access#signups" class="actions">
<input type="hidden" name="days" value="{{ $days }}">
<label style="min-width:0;max-width:100%">Signup source
<select name="source">
<option value="">All sources</option>
@foreach($counts as $code=>$count)
<option value="{{ $code }}" @selected($code===$source)>{{ $titles[$code] ?? 'Unavailable' }}{{ str_starts_with($code,'a')?' #'.substr($code,1):'' }} ({{ $count }})</option>
@endforeach
</select></label>
<button>Filter</button><a class="link" href="/admin/early-access#signups">Reset</a>
</form>
<form method="post" action="/admin/early-access#signups" class="actions">
@csrf
<input type="hidden" name="days" value="{{ $days }}"><input type="hidden" name="source" value="{{ $source }}">
<input type="email" required maxlength="254" name="email" value="{{ $email }}" placeholder="Exact email address" aria-label="Exact email address" autocomplete="off">
<button>Find signup</button>
@if($email)<a class="link" href="/admin/early-access?days={{ $days }}&amp;source={{ $source }}#signups">Clear search</a>@endif
</form>
<div class="panel list">
@forelse($entries as $entry)
<div class="entry reportRow">
<div><b>{{ $entry->email }}</b><small>{{ $entry->created_at }} UTC</small></div>
<div><small>Signup source</small>{{ $titles[$entry->source] ?? 'Unavailable' }}</div>
<div><small>{{ $entry->coins }} coins</small>{{ $entry->claimed_at?'Claimed':($entry->sent_at?'Email sent':'Reserved') }}</div>
</div>
@empty
<p class="empty">No signups match this selection.</p>
@endforelse
</div>
@if($entries->hasPages())
<nav class="actions" aria-label="Signup pages">
@if($entries->previousPageUrl())<a class="btn" href="{{ $entries->previousPageUrl() }}">Previous</a>@endif
Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}
@if($entries->nextPageUrl())<a class="btn" href="{{ $entries->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
</section>
@endsection
