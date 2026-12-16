<label>Series title<input name="title" required maxlength="100" placeholder="Name your series" value="{{ old('title',$show->title??'') }}"></label>
<label>Genre<select name="genre">@foreach(\App\Http\Controllers\StudioController::GENRES as $genre)<option @selected(old('genre',$show->genre??'')===$genre)>{{ $genre }}</option>@endforeach</select></label>
<label>Synopsis<textarea name="synopsis" maxlength="800" rows="4" placeholder="What makes this story worth watching?" required>{{ old('synopsis',$show->synopsis??'') }}</textarea></label>
