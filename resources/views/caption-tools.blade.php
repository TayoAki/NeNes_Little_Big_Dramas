@foreach($subtitles[$episode->id]??[] as $track)
<form method="post" action="/creator/series/{{ $show->id }}/captions/{{ $episode->id }}">@csrf
<a href="/captions/{{ $episode->id }}/{{ $track->lang }}.vtt" download>Download {{ $track->lang }} subtitles</a>
@if($editing)<input type="hidden" name="lang" value="{{ $track->lang }}"><button class="link" name="remove" value="1">Remove</button>@endif
</form>
@endforeach
@if($editing)
<details><summary>Add or replace subtitles</summary>
<form class="stack" method="post" enctype="multipart/form-data" action="/creator/series/{{ $show->id }}/captions/{{ $episode->id }}">@csrf
<label>Language code<input required name="lang" placeholder="en or es-MX" maxlength="12"></label>
<label>WebVTT · 512 KB max<input required name="file" type="file" accept=".vtt"></label>
<button>Save subtitles</button></form></details>
@endif
