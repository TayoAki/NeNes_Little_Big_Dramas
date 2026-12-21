<label>Series title<input name="title" required maxlength="100" placeholder="Name your series" value="{{ old('title',$show->title??'') }}"></label>
<label>Genre<select name="genre">@foreach(\App\Http\Controllers\StudioController::GENRES as $genre)<option @selected(old('genre',$show->genre??'')===$genre)>{{ $genre }}</option>@endforeach</select></label>
<label>Synopsis<textarea name="synopsis" maxlength="800" rows="4" placeholder="What makes this story worth watching?" required>{{ old('synopsis',$show->synopsis??'') }}</textarea></label>
<fieldset class="stack">
<legend>Release settings</legend>
<label>Free episodes from the start<input type="number" min="1" max="30" required name="free_count" value="{{ old('free_count',$show->free_count??1) }}"></label>
<small>Each later episode costs {{ config('viewer.unlock_price') }} test coins. Set 30 for an entirely free series.</small>
<label>Audience<select name="rating">@foreach(['all'=>'All audiences','18+'=>'Adults only · 18+'] as $value=>$label)<option value="{{ $value }}" @selected(old('rating',$show->rating??'all')===$value)>{{ $label }}</option>@endforeach</select></label>
</fieldset>
<fieldset class="stack"><legend>Rights · required before submission</legend>
<label>License or rights reference<input name="rights_ref" maxlength="250" placeholder="Agreement ID or original work declaration" value="{{ old('rights_ref',$show->rights_ref??'') }}"></label>
<label>First licensed day · UTC<input type="date" name="starts" value="{{ old('starts',$show->starts??'') }}"></label>
<label>Last licensed day · UTC<input type="date" name="ends" value="{{ old('ends',$show->ends??'') }}"></label>
<label>Territories<input name="territories" placeholder="* for worldwide or US,CA" value="{{ old('territories',$show->territories??'') }}"></label>
<small>Rights details are required before submission. Regional releases require a trusted country source.</small>
</fieldset>
