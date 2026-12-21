@extends('workspace')
@section('title',$show->title)
@section('body')
@php($editing=$show->status==='draft' && $show->owner_id===auth()->id())
<a href="{{ $show->owner_id===auth()->id()?'/creator':'/admin' }}">← Back to series</a>
<div class="actions"><h1>{{ $show->title }}</h1><span class="pill {{ $show->status }}">{{ ucfirst($show->status) }}</span></div>
<p>{{ $show->genre }} · {{ $show->owner }}</p>
@if($editing)
<nav class="actions" aria-label="Draft sections">
<a href="#details">Details</a><a href="#upload">Upload</a>
@if(count($episodes))<a href="#episodes">Episodes &amp; subtitles</a>@endif
<a href="#submit">Submit</a>
</nav>
@elseif($show->status==='published')
<a href="/#series/{{ 100+$show->id }}">Open in viewer →</a>
@elseif($show->status==='review' && !auth()->user()->can('admin'))
<p>Awaiting a decision. Return here for review notes.</p>
@endif
@if($show->feedback)<div class="notice">Review notes · {{ $show->feedback }}</div>@endif
@php($stats=\App\Http\Controllers\ViewingController::stats($show->id))
<details class="panel"><summary>Audience insights · {{ $stats['total'] }} viewers</summary>
<small>{{ $stats['updated_at'] ? 'Report updated '.$stats['updated_at'].' UTC' : 'First report pending. Refresh in a minute.' }}</small>
<h3>Series completion · {{ $stats['total'] ? round(100*$stats['finished']/$stats['total'],1).'%' : '—' }}</h3>
<p>{{ $stats['finished'] }} of {{ $stats['total'] }} watched at least 90% of every current episode within seven days of starting. Recent starts included.</p>
<h3>Next-day retention · {{ $stats['eligible'] ? round(100*$stats['returned']/$stats['eligible'],1).'%' : '—' }}</h3>
<p>{{ $stats['returned'] }} of {{ $stats['eligible'] }} returned to this series the following UTC day. Only complete follow-up days count.</p>
<small>Counts use signed-in accounts and separate guest sessions. Replays and overlapping intervals count once toward completion.</small>
</details>
<div class="columns"><div>
<section class="panel" id="details">
@if($show->cover)<img class="cover" alt="Series cover" src="/media/{{ $show->cover }}">@endif
@if($editing)
<form method="post" class="stack" enctype="multipart/form-data">@csrf
<input type="hidden" name="action" value="cover">
<label>Portrait cover · JPG, PNG or WebP, up to 1.5 MB<input required name="file" type="file" data-max="1.5" accept="image/jpeg,image/png,image/webp"></label>
<button>{{ $show->cover?'Replace cover':'Upload cover' }}</button>
</form>
<h2>Series details</h2>
<form method="post" class="stack">@csrf<input type="hidden" name="action" value="details">
@include('fields')<button>Save changes</button></form>
@else
<p>{{ $show->synopsis }}</p>
<p>{{ $show->free_count }} free · Audience {{ $show->rating }}</p>
<p>Rights reference · {{ $show->rights_ref ?: 'Missing' }}</p><p>Territories · {{ $show->territories }} · {{ $show->starts }} through {{ $show->ends }} UTC</p>
@endif
</section></div>
<div>
@if($editing)
<section class="panel" id="upload">
@if($stream)
@include('stream-upload')
@elseif($pending)
<p>Stream access is unavailable. Contact your administrator.</p>
@else
<h2>Add episode {{ $show->episodes+1 }}</h2>
<form class="stack" enctype="multipart/form-data" method="post">@csrf<input type="hidden" name="action" value="episode">
<label>Episode title<input required maxlength="100" name="label" value="{{ old('label') }}"></label>
<label>MP4 video · H.264, up to 7 MB<input type="file" data-max="7" required name="file" accept="video/mp4"></label>
<button>Upload episode</button>
</form>
@endif
</section>
@endif
<section id="episodes" class="panel"><h2>Episodes · {{ count($episodes) }}</h2>
@forelse($episodes as $episode)
<div class="episode"><b>{{ $episode->position }}. {{ $episode->label }}</b>
@if($episode->stream_state==='ready')
<video playsinline controls preload="none" data-stream="{{ $episode->id }}">@foreach($subtitles[$episode->id]??[] as $track)<track kind="subtitles" label="{{ $track->lang }}" srclang="{{ $track->lang }}" src="/captions/{{ $episode->id }}/{{ $track->lang }}.vtt">@endforeach</video>
<button type="button" data-preview="{{ $episode->id }}">Preview episode</button>
@elseif($episode->stream_state)
<small>{{ ucfirst($episode->stream_state) }}</small>
@else
<video playsinline controls preload="none" src="/media/{{ $episode->id }}">@foreach($subtitles[$episode->id]??[] as $track)<track kind="subtitles" label="{{ $track->lang }}" srclang="{{ $track->lang }}" src="/captions/{{ $episode->id }}/{{ $track->lang }}.vtt">@endforeach</video>
@endif
@include('caption-tools')
@if($editing && $loop->last)
<form method="post" onsubmit="return confirm('Remove the last episode from this draft?')">@csrf<input type="hidden" name="action" value="remove"><input type="hidden" name="position" value="{{ $episode->position }}"><button class="link">Remove last episode</button></form>
@if($episode->stream_state)<small>Removing an episode leaves the source in Bunny Stream.</small>@endif
@endif</div>
@empty<p>Upload your first episode to preview it here.</p>@endforelse
</section>
@if($editing)
<section id="submit" class="panel"><h2>Submit for review</h2><p>Save your edits first. Submitting locks this draft until an admin reviews it. Free episodes from the start · {{ $show->free_count }}</p>
<form method="post">@csrf<input type="hidden" name="action" value="submit">
<button class="hot" @disabled(!$show->episodes||!$show->cover||$pending)>Submit for review</button></form></section>
@elseif($show->status==='review' && !auth()->user()->can('admin'))
<div class="notice">Waiting for admin review. Check here for feedback.</div>
@endif
@can('admin')
@if(in_array($show->status,['review','published']))
<section class="panel"><h2>{{ $show->status==='review'?'Review series':'Publication' }}</h2>
@if($show->status==='review')
<p>Check the cover, playback and publishing rights before release.</p>
<form method="post" action="/admin/series/{{ $show->id }}">@csrf<label><input type="checkbox" style="width:auto" required name="approve_rights" value="1"> I checked the license, territories, dates and rating.</label><button class="hot" name="decision"  value="publish">Publish series</button></form>
@else<p>Unpublishing removes viewer access, including previously unlocked episodes, while the series is offline.</p>@endif
<form class="stack" method="post" action="/admin/series/{{ $show->id }}">@csrf
<label>Feedback for creator<textarea name="feedback" required maxlength="600" rows="3"></textarea></label>
<button name="decision" value="{{ $show->status==='review'?'return':'unpublish' }}">{{ $show->status==='review'?'Request changes':'Unpublish and return to draft' }}</button>
</form></section>
@endif
@endcan
</div></div>
@if($episodes->contains('stream_state','ready'))<script src="/stream-player.js?v=release3"></script>@endif
@endsection
