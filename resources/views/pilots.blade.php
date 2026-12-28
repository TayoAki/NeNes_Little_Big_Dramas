@extends('workspace')
@section('title', 'Pilot performance')
@section('body')
<style>
.pilotTools{justify-content:space-between}
.pilotTools select{width:auto;margin:0}
.pilotLine{display:grid;grid-template-columns:minmax(0,2fr) repeat(4,minmax(0,1fr)) minmax(0,1.3fr);gap:12px;text-align:right;padding:20px;align-items:center;font-variant-numeric:tabular-nums}
.pilotLine+.pilotLine{border-top:1px solid #ffffff16}
.pilotLine>div:first-child{text-align:left;overflow-wrap:anywhere}
.pilotLine b{font-size:18px}
.pilotLine small{font-size:13px}
.pilotLine .active b{color:#ffadc0}
.pilotLine small.mobile{display:none}
.pilotLine progress{width:100%;display:block;height:7px;accent-color:#ff4972}
@media(max-width:800px){
 .pilotLine{grid-template-columns:repeat(3,minmax(0,1fr));text-align:left;padding:16px;gap:14px 8px}
 .pilotLine>div:first-child{grid-column:1/-1}
 .pilotLine>div:last-child{grid-column:span 2}
 .pilotLine small.mobile{display:block}
 .pilotLine.pilotLabels{display:none}
}
</style>
<a href="/admin#early-access" class="link">← Release overview</a>
<h1>Pilot performance</h1>
<p>Compare first plays, completions and new early access signups for each pilot on Bonita.</p>
<div class="actions pilotTools">
<nav class="actions" aria-label="First play period">
@foreach([0=>'All time',7=>'Last 7 days',30=>'Last 30 days'] as $period=>$label)
<a class="btn {{ $period === $days?'hot':'' }}" href="/admin/pilots?days={{ $period }}&amp;sort={{ $sort }}" @if($period===$days) aria-current="true" @endif>{{ $label }}</a>
@endforeach
</nav>
@php($metrics = ['started'=>'Viewers','finished'=>'Finished','completion'=>'Finish rate','joined'=>'Signed up','conversion'=>'Signup rate'])
<form class="actions" action="/admin/pilots">
<input type="hidden" name="days" value="{{ $days }}">
<label for="sort">Rank by</label>
<select id="sort" name="sort">
@foreach($metrics as $key=>$label)
<option value="{{ $key }}" @selected($key===$sort)>{{ $label }}</option>
@endforeach
</select><button>Apply</button>
</form>
</div>
<section class="panel list" aria-label="Pilots ranked by {{ $metrics[$sort] }}">
<div class="pilotLine pilotLabels"><div>Pilot</div>
@foreach($metrics as $label)<div>{{ $label }}</div>@endforeach
</div>
@foreach($pilots as $pilot)
<div class="pilotLine">
<div><b>{{ $pilot['title'] }}</b><small>{{ str_starts_with($pilot['code'],'a')?'Episode 1 · Series #'.substr($pilot['code'],1):'Illustrated preview' }}</small></div>
@foreach($metrics as $key=>$label)
<div class="{{ $sort===$key?'active':'' }}">
<small class="mobile">{{ $label }}</small>
@if(in_array($key,['completion','conversion']))
<b>{{ is_null($pilot[$key])?'—':number_format($pilot[$key],1).'%' }}</b>
@if(!is_null($pilot[$key]))
<progress aria-label="{{ $label }} for {{ $pilot['title'] }}" value="{{ $pilot[$key] }}" max="100"></progress>
@endif
@if($key==='conversion')<small>{{ number_format($pilot['tracked']) }} tracked</small>@endif
@else
<b>{{ number_format($pilot[$key]) }}</b>
@endif
</div>
@endforeach
</div>
@endforeach
</section>
<section class="panel">
<h2>How to read the numbers</h2>
<p><b>Viewers</b> counts each account or guest session once per pilot, grouped by first playback in the selected period. Replays don’t add viewers. A new guest session can count the same person again.</p>
<p><b>Finished</b> means at least 90% of the pilot actually played, including across visits. Skipping ahead doesn’t count. Finish rate uses all viewers.</p>
<p><b>Signup rate</b> divides new viewers who joined through that show after starting it by tracked viewers. Older plays without signup tracking still count toward views and finishes. A dash means there is no denominator yet.</p>
<p>Compare audience sizes alongside rates. A high rate from a handful of viewers may change quickly. Plays outside Bonita are excluded.</p>
<a class="link" href="/admin/early-access?days={{ $days }}">See all signups by registration date →</a>
</section>
@endsection
