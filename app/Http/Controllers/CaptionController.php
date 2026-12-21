<?php

namespace App\Http\Controllers;

use App\Release;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CaptionController extends Controller
{
    public function show(int $asset, string $lang)
    {
        $a = Release::asset($asset);
        abort_unless($a && Gate::allows('view-studio-asset', $a), 404);
        $body = DB::table('captions')->where(['asset_id' => $asset, 'lang' => $lang])->value('body');
        abort_if($body === null, 404);

        return response($body, 200, ['Content-Type' => 'text/vtt; charset=utf-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function save(Request $request, int $id, int $asset)
    {
        $data = $request->validate(['lang' => ['required', 'regex:/^[a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8})?$/D'], 'file' => 'required_unless:remove,1|file|max:512|extensions:vtt']);
        $key = ['asset_id' => $asset, 'lang' => strtolower($data['lang'])];
        DB::transaction(function () use ($id, $asset, $request, $key) {
            $a = Release::asset($asset, true);
            abort_unless($a && $a->id === $id && $a->position && $a->owner_id === $request->user()->id, 404);
            abort_unless($a->status === 'draft', 409);
            if ($request->boolean('remove')) {
                DB::table('captions')->where($key)->delete();

                return;
            }
            $body = str_replace(["\r\n", "\r"], "\n", $request->file('file')->get());
            $body = preg_replace('/^\xEF\xBB\xBF/', '', $body);
            $blocks = preg_split('/\n[ \t]*\n+/', trim($body));
            $valid = mb_check_encoding($body, 'UTF-8') && ! str_contains($body, "\0") && preg_match('/^WEBVTT(?:[ \t][^\n]*)?$/D', array_shift($blocks)) && count($blocks) > 0;
            $time = '((?:[0-9]{2,}:)?[0-5][0-9]:[0-5][0-9]\\.[0-9]{3})';
            $seconds = fn ($v) => array_reduce(explode(':', $v), fn ($n, $x) => 60 * $n + (float) $x, 0);
            foreach ($blocks as $block) {
                if (! preg_match('/^(?:[^\n]+\n)?'.$time.'[ \t]+-->[ \t]+'.$time.'(?:[ \t][^\n]*)?\n.+/s', $block, $m) || $seconds($m[1]) >= $seconds($m[2])) {
                    $valid = false;
                }
            }
            if (! $valid) {
                throw ValidationException::withMessages(['file' => 'Use UTF-8 WebVTT with a WEBVTT header, a blank line and timed caption cues.']);
            }
            DB::table('captions')->updateOrInsert($key, ['body' => $body]);
        });

        return back()->with('notice', 'Subtitles updated.');
    }
}
