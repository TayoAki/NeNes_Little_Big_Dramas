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
#thresholds{margin:18px 0}
#thresholds fieldset{margin:16px 0;border:1px solid #ffffff30;border-radius:10px;min-width:0}
.thresholdGrid,.decisions{display:grid;gap:10px;grid-template-columns:repeat(2,minmax(0,1fr))}
.decisions{grid-template-columns:repeat(5,minmax(0,1fr));margin-bottom:14px}
.greenlight{--tone:#88eac9}.retest{--tone:#ffda90}.pause{--tone:#ff93aa}.collecting{--tone:#b9c8e9}
.decisions button{background:#1a1921;justify-content:space-between;gap:5px;color:var(--tone,white);border:1px solid #ffffff18;padding:12px;text-align:left}
.decisions button[aria-pressed=true]{border-color:currentColor;background:#302a39}
.pilotLine[hidden]{display:none}
.pilotLine .advice{display:inline-block;color:var(--tone);font-weight:bold;margin:7px 0 2px}
@media(max-width:900px){.decisions{grid-template-columns:1fr 1fr}.decisions button:first-child{grid-column:1/-1}}
@media(max-width:520px){.thresholdGrid{grid-template-columns:1fr}}
</style>
<a href="/admin#early-access" class="link">← Release overview</a>
<h1>Pilot performance</h1>
<p>Compare first plays, completions and new early access signups for each pilot on Bonita.</p>
<details class="panel" id="thresholds" @if($errors->any()) open @endif>
<summary>Adjust thresholds</summary>
<p>These settings apply to all admins and reporting periods. Saving recalculates the recommendations without changing any releases.</p>
<form method="post" action="/admin/pilots/thresholds">
@csrf
<input type="hidden" name="days" value="{{ $days }}">
<input type="hidden" name="sort" value="{{ $sort }}">
<label>Minimum tracked viewers
<input type="number" min="1" max="1000000000" required name="min_viewers" value="{{ old('min_viewers',$rules['min_viewers']) }}"></label>
@foreach(['green'=>'Greenlight when both rates reach these targets','pause'=>'Pause when both rates fall below these floors'] as $prefix=>$heading)
<fieldset>
<legend>{{ $heading }}</legend>
<div class="thresholdGrid">
@foreach(['finish'=>'Finish rate (%)','signup'=>'Signup rate (%)'] as $metric=>$label)
@php($name = $prefix.'_'.$metric)
<label>{{ $label }}
<input type="number" required min="0" max="100" step="0.01" name="{{ $name }}" value="{{ old($name,(float)$rules[$name]) }}"></label>
@endforeach
</div>
</fieldset>
@endforeach
<small>Other results get Retest. Pilots below the audience minimum stay in Collecting data. Decisions use unrounded rates.</small>
<div class="actions"><button class="hot">Save thresholds</button>
<button type="button" id="defaults">Load defaults</button></div>
@if(isset($rules['updated_at']))<small>Last saved {{ $rules['updated_at'] }} UTC</small>@endif
</form>
</details>
<script>
document.querySelector('#defaults').onclick=function(){
 const defaults = {{ Js::from(\App\PilotRules::DEFAULTS) }}
 for(const [field,value] of Object.entries(defaults))this.form.elements[field].value=value
 this.form.elements.min_viewers.focus()
}
</script>
<p>Greenlight at {{ number_format($rules['min_viewers']) }} tracked viewers, {{ (float)$rules['green_finish'] }}% completion and {{ (float)$rules['green_signup'] }}% signup. Pause below both {{ (float)$rules['pause_finish'] }}% completion and {{ (float)$rules['pause_signup'] }}% signup once the audience minimum is met.</p>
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
<div class="decisions" role="group" aria-label="Filter recommendations">
@foreach(['all'=>'All pilots'] + $labels as $value=>$label)
<button type="button" class="{{ $value }}" aria-pressed="{{ $value==='all'?'true':'false' }}" data-filter="{{ $value }}">{{ $label }} <b>{{ $value==='all'?$pilots->count():$pilots->where('decision',$value)->count() }}</b></button>
@endforeach
</div>
<section class="panel list" aria-label="Pilots ranked by {{ $metrics[$sort] }}">
<div class="pilotLine pilotLabels"><div>Pilot</div>
@foreach($metrics as $label)<div>{{ $label }}</div>@endforeach
</div>
@foreach($pilots as $pilot)
<div class="pilotLine" data-decision="{{ $pilot['decision'] }}">
<div><b>{{ $pilot['title'] }}</b><small>{{ str_starts_with($pilot['code'],'a')?'Episode 1 · Series #'.substr($pilot['code'],1):'Illustrated preview' }}</small>
<small class="advice {{ $pilot['decision'] }}">{{ $labels[$pilot['decision']] }}</small>
<small>{{ $pilot['reason'] }}</small></div>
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
<p id="noMatches" class="empty" role="status" hidden>No pilots match this recommendation in the selected period.</p>
</section>
<script>
const filters=document.querySelectorAll('[data-filter]')
filters.forEach(btn=>btn.onclick=()=>{
 filters.forEach(other=>other.setAttribute('aria-pressed',String(btn===other)))
 const rows=document.querySelectorAll('[data-decision]')
 rows.forEach(row=>row.hidden=btn.dataset.filter!=='all' && row.dataset.decision!==btn.dataset.filter)
 document.querySelector('#noMatches').hidden=Array.from(rows).some(row=>!row.hidden)
})
</script>
<section class="panel">
<h2>How to read the numbers</h2>
<p><b>Viewers</b> counts each account or guest session once per pilot, grouped by first playback in the selected period. Replays don’t add viewers. A new guest session can count the same person again.</p>
<p><b>Finished</b> means at least 90% of the pilot actually played, including across visits. Skipping ahead doesn’t count. Finish rate uses all viewers.</p>
<p><b>Signup rate</b> divides new viewers who joined through that show after starting it by tracked viewers. Older plays without signup tracking still count toward views and finishes. A dash means there is no denominator yet.</p>
<p>Compare audience sizes alongside rates. A high rate from a handful of viewers may change quickly. Plays outside Bonita are excluded.</p>
<a class="link" href="/admin/early-access?days={{ $days }}">See all signups by registration date →</a>
</section>
@endsection
