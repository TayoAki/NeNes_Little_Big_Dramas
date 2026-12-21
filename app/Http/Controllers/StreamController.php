<?php

namespace App\Http\Controllers;

use App\Release;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class StreamController extends Controller
{
    public static function enabled(): bool
    {
        return ctype_digit(config('stream.library')) && (int) config('stream.library') > 0
            && filled(config('stream.api')) && filled(config('stream.token'))
            && preg_match('/^[a-z0-9-]+\.b-cdn\.net$/iD', (string) config('stream.host'));
    }

    private function api(): PendingRequest
    {
        abort_unless(self::enabled(), 503, 'Streaming is not configured.');

        return Http::baseUrl('https://video.bunnycdn.com/library/'.config('stream.library'))
            ->acceptJson()->withHeaders(['AccessKey' => config('stream.api')])
            ->withoutRedirecting()->connectTimeout(5)->timeout(15);
    }

    public function begin(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['label' => 'required|string|max:100', 'fingerprint' => 'required|regex:/^[a-f0-9]{64}$/D']);

        return DB::transaction(function () use ($id, $request, $data) {
            $show = DB::table('shows')->where('owner_id', $request->user()->id)->where('id', $id)->lockForUpdate()->first();
            abort_unless($show, 404);
            abort_unless($show->status === 'draft', 409, 'Only drafts can receive uploads.');
            $last = DB::table('studio_assets')->where('show_id', $id)->orderByDesc('position')->first(['id', 'position', 'stream_state', 'stream_file', 'stream_library', 'stream_video', 'label']);
            $library = config('stream.library');
            $api = $this->api();
            if ($last?->stream_state && $last->stream_state !== 'ready') {
                abort_unless($last->stream_library === $library && $last->stream_state === 'uploading' && $last->stream_file === $data['fingerprint'], 409, 'Finish the pending episode or remove it first.');
                $video = $last->stream_video;
                $asset = $last->id;
            } else {
                $position = ($last->position ?? 0) + 1;
                abort_if($position > 30, 422, 'This series already has 30 episodes.');
                try {
                    $response = $api->post('videos', ['title' => $data['label']]);
                } catch (ConnectionException) {
                    abort(503, 'Could not reach Bunny Stream. Try again later.');
                }
                $video = $response->json('guid');
                abort_unless($response->successful() && is_string($video) && Str::isUuid($video), 502, 'Bunny could not start this upload. Check your library settings.');
                $asset = DB::table('studio_assets')->insertGetId([
                    'show_id' => $id, 'position' => $position, 'label' => $data['label'], 'bytes' => 0, 'payload' => '', 'mime' => 'application/vnd.apple.mpegurl',
                    'stream_library' => $library, 'stream_video' => $video, 'stream_state' => 'uploading', 'stream_file' => $data['fingerprint'],
                ]);
                DB::table('shows')->where('id', $id)->update(['updated_at' => now()]);
            }
            $expires = now()->addHours(6)->timestamp;
            $signature = hash('sha256', $library.config('stream.api').$expires.$video);

            return response()->json(compact('asset', 'video', 'expires', 'signature', 'library'))->header('Cache-Control', 'no-store');
        });
    }

    public function status(Request $request, int $id, int $asset): JsonResponse
    {
        $row = DB::table('studio_assets as a')->join('shows as s', 's.id', '=', 'a.show_id')
            ->where('s.owner_id', $request->user()->id)->where('s.id', $id)->where('s.status', 'draft')
            ->where('a.id', $asset)->whereNotNull('a.stream_video')->first(['a.stream_video', 'a.stream_state', 'a.stream_library']);
        abort_unless($row, 404);
        abort_unless($row->stream_library === config('stream.library'), 409, 'This episode belongs to a different library.');
        if ($row->stream_state === 'ready') {
            return response()->json(['state' => 'ready']);
        }
        try {
            $result = $this->api()->get('videos/'.$row->stream_video);
        } catch (ConnectionException) {
            abort(503, 'Could not reach Bunny. Check again in a moment.');
        }
        abort_unless($result->successful() && $result->json('guid') === $row->stream_video && is_numeric($result->json('status')), 502, 'Could not verify processing status.');
        $state = match ((int) $result->json('status')) {
            3 => 'ready',5,8 => 'failed',0,6 => 'uploading',default => 'processing'
        };
        DB::table('studio_assets')->where('id', $asset)->where('stream_state', $row->stream_state)->update(['stream_state' => $state]);

        return response()->json(compact('state'));
    }

    public function playback(Request $request, int $asset): JsonResponse
    {
        $row = Release::asset($asset);
        abort_unless($row && $row->stream_state === 'ready' && Gate::allows('view-studio-asset', $row), 404);
        abort_unless(self::enabled() && $row->stream_library === config('stream.library'), 503);
        $path = '/'.$row->stream_video.'/';
        $expires = now()->addMinutes(60)->timestamp;
        if ($row->status === 'published' && $row->ends && Release::available($row)) {
            $expires = min($expires, Carbon::parse($row->ends, 'UTC')->addDay()->timestamp);
        }
        $mac = hash_hmac('sha256', $path.$expires.'token_path='.$path, config('stream.token'), true);
        $token = 'HS256-'.rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
        $url = 'https://'.config('stream.host').'/bcdn_token='.$token.'&expires='.$expires.'&token_path='.rawurlencode($path).$path.'playlist.m3u8';

        return response()->json(compact('url'))->header('Cache-Control', 'private, no-store');
    }
}
