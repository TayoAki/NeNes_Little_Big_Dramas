<h2>{{ $pending ? 'Episode '.$pending->position : 'Add episode '.($show->episodes+1) }}</h2>
<form id="stream-upload" class="stack" data-endpoint="/creator/series/{{ $show->id }}/stream" data-pending="{{ $pending?->id }}" data-state="{{ $pending?->stream_state }}">
@csrf
<label>Episode title<input name="label" required maxlength="100" value="{{ $pending?->label }}" @readonly($pending)></label>
<div id="select-file" @if($pending && $pending->stream_state!=='uploading') hidden @endif>
<label>Full episode · MP4<input type="file" accept="video/mp4,.mp4" name="episode" required></label>
<p>Select the same file on this device to resume an interrupted upload.</p>
<button type="submit" class="hot" disabled>{{ $pending?'Resume upload':'Upload episode' }}</button>
</div>
<progress hidden max="100" value="0" style="width:100%;accent-color:#ff365f"></progress>
<output aria-live="polite">Preparing uploader…</output>
<div><button type="button" id="pause-transfer" hidden>Pause</button>
<button type="button" id="check-transfer" hidden>Check status</button></div>
</form>
<style>#stream-upload [hidden]{display:none}</style>
<script defer src="/lib/tus-4.3.1.js"></script>
<script defer src="/stream-upload.js"></script>
