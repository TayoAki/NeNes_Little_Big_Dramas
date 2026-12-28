<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Release;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class StudioController extends Controller
{
    public const GENRES = ['Drama', 'Romance', 'Comedy', 'Fantasy', 'Mystery', 'Thriller', 'Action', 'Family'];

    public function login(Request $r, string $portal): View|RedirectResponse
    {
        if ($r->user()?->can($portal === 'admin' ? 'admin' : 'studio')) {
            return redirect('/'.$portal);
        }

        return view($portal === 'admin' ? 'admin-login' : 'creator-login');
    }

    public function authenticate(Request $r, string $portal): RedirectResponse
    {
        $credentials = $r->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:72']);
        if (! Auth::attemptWhen($credentials, fn (User $user) => $user->can($portal === 'admin' ? 'admin' : 'studio'))) {
            throw ValidationException::withMessages(['email' => 'Check your credentials and workspace access.']);
        }
        $r->session()->regenerate();

        return redirect('/'.$portal);
    }

    public function setup(Request $r): View|RedirectResponse
    {
        if ($r->user()->can('admin')) {
            return redirect('/admin');
        }
        abort_unless(DB::table('studio_setup')->whereNotNull('digest')->where('expires_at', '>', now())->exists(), 410);

        return view('access');
    }

    public function activate(Request $r): RedirectResponse
    {
        $r->validate(['password' => 'required|current_password:web', 'current_password' => 'required|string|size:48']);
        DB::transaction(function () use ($r) {
            $setup = DB::table('studio_setup')->where('id', 1)->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($setup?->digest, 410);
            if (! hash_equals($setup->digest, hash('sha256', $r->input('current_password')))) {
                throw ValidationException::withMessages(['code' => 'Invalid activation code.']);
            }
            abort_if(User::where('role', 'admin')->exists(), 409);
            DB::table('studio_setup')->where('id', 1)->update(['digest' => null]);
            DB::table('users')->where('id', $r->user()->id)->update(['role' => 'admin', 'remember_token' => null]);
            DB::table('sessions')->where('user_id', $r->user()->id)->delete();
        });
        $r->session()->regenerate();

        return redirect('/admin')->with('notice', 'Admin access activated. Your account can also open Creator Studio.');
    }

    private static function shows()
    {
        return DB::table('shows')->join('users', 'users.id', '=', 'shows.owner_id')
            ->select('shows.*', 'users.email as owner')
            ->selectSub(DB::table('studio_assets')->selectRaw('count(*)')->whereColumn('show_id', 'shows.id')->where('position', '>', 0), 'episodes')
            ->selectSub(DB::table('studio_assets')->select('id')->whereColumn('show_id', 'shows.id')->where('position', 0), 'cover');
    }

    public static function catalog(int $page = 1): array
    {
        // Always apply licensing on primary. Only cache the shareable projection.
        $today = now('UTC')->toDateString();
        $country = strtoupper((string) (config('viewer.country_header') ? request()->header(config('viewer.country_header')) : ''));
        $query = DB::table('shows')->where('status', 'published')->whereNotNull('approved_at')
            ->whereNotNull('rights_ref')->where('rights_ref', '!=', '')->where('starts', '<=', $today)->where('ends', '>=', $today)
            ->when(! session('adult'), fn ($q) => $q->where('rating', 'all'))
            ->where(function ($q) use ($country) {
                $q->where('territories', '*');
                if (preg_match('/^[A-Z]{2}$/D', $country)) {
                    $q->orWhere('territories', $country)->orWhere('territories', 'like', $country.',%')
                        ->orWhere('territories', 'like', '%,'.$country)->orWhere('territories', 'like', '%,'.$country.',%');
                }
            });
        $set = $query->orderByDesc('published_at')->orderByDesc('id')->simplePaginate(24, ['id', 'updated_at', 'approved_at', 'free_count'], 'page', $page);
        $ids = collect($set->items())->pluck('id');
        $load = function () use ($ids) {
            if ($ids->isEmpty()) {
                return [];
            }
            $published = self::shows()->whereIn('shows.id', $ids)->orderByDesc('published_at')->orderByDesc('shows.id')->get()->filter(fn ($s) => Release::available($s));
            $media = DB::table('studio_assets')->whereIn('show_id', $ids)->where('position', '>', 0)->orderBy('position')->get(['id', 'show_id', 'label', 'stream_state'])->groupBy('show_id');
            $clips = $media->flatten();
            $languages = DB::table('captions')->whereIn('asset_id', $clips->pluck('id'))->get(['asset_id', 'lang'])->groupBy('asset_id');
            foreach ($clips as $clip) {
                $clip->languages = ($languages[$clip->id] ?? collect())->pluck('lang')->all();
            }

            return $published->filter(fn ($s) => isset($media[$s->id]))->values()->map(fn ($s) => ['id' => $s->id, 'published' => $s->published_at ? substr($s->published_at, 0, 10) : null, 'name' => $s->title, 'plot' => $s->synopsis, 'genre' => $s->genre, 'img' => '/media/'.$s->cover, 'count' => (int) $s->episodes, 'rating' => $s->rating, 'free' => min($s->episodes, $s->free_count), 'clips' => $media[$s->id]->values()->map(fn ($clip) => (array) $clip)->all()])->all();
        };
        $key = 'catalog:v3:'.hash('sha256', json_encode($set->items()));
        $shows = Cache::store(config('viewer.shared_store'))->remember($key, 90, $load);

        // Only aggregate the already licensed, visible titles in this page.
        if ($shows) {
            $series = array_map(fn ($show) => 'a'.$show['id'], $shows);
            $trendKey = 'discovery:week:'.$today.':'.hash('sha256', implode(',', $series));
            $order = Cache::store(config('viewer.shared_store'))->remember($trendKey, 900, function () use ($series) {
                return DB::table('view_days')->whereIn('series', $series)
                    ->whereBetween('day', [now('UTC')->subDays(6)->toDateString(), now('UTC')->toDateString()])
                    ->groupBy('series')->havingRaw('count(distinct audience) >= 10')
                    ->selectRaw('series, count(distinct audience) as viewers')
                    ->pluck('viewers', 'series')->all();
            });
            foreach ($shows as $index => $show) {
                if (isset($order['a'.$show['id']])) {
                    $shows[$index]['trend'] = $order['a'.$show['id']];
                }
            }
        }

        return ['shows' => $shows, 'next' => $set->hasMorePages() ? $page + 1 : null];
    }

    public function admin(Request $r): View
    {
        $q = trim(substr($r->string('q')->toString(), 0, 120));
        $people = User::when($q !== '', fn ($query) => $query->whereLike('email', '%'.$q.'%'))->orderByDesc('id')->paginate(20)->withQueryString();
        $counts = User::selectRaw('role,count(*) as total')->groupBy('role')->pluck('total', 'role');
        $shows = self::shows()->orderByDesc('shows.updated_at')->get();

        return view('studio', compact('shows', 'people', 'counts', 'q') + ['admin' => true, 'early' => EarlyAccessController::summary()]);
    }

    public function role(Request $r, int $id): RedirectResponse
    {
        $data = $r->validate(['role' => 'required|in:creator,viewer']);
        abort_unless(User::whereKey($id)->where('role', '!=', 'admin')->update($data), 403);

        return back()->with('notice', 'Access updated.');
    }

    public function creator(Request $r): View
    {
        $shows = self::shows()->where('owner_id', $r->user()->id)->orderByDesc('shows.updated_at')->orderByDesc('shows.id')->paginate(20);
        $totals = DB::table('shows')->where('owner_id', $r->user()->id)->selectRaw("count(*) as total, count(case when status='review' then 1 end) as review, count(case when status='published' then 1 end) as published")->first();
        $totals->episodes = DB::table('studio_assets')->join('shows', 'shows.id', '=', 'studio_assets.show_id')->where('owner_id', $r->user()->id)->where('position', '>', 0)->count();

        return view('studio', compact('shows', 'totals') + ['admin' => false]);
    }

    private function details(Request $r): array
    {
        $data = $r->validate([
            'free_count' => 'sometimes|required|integer|min:1|max:30', 'rating' => 'sometimes|required|in:all,18+',
            'starts' => 'nullable|date_format:Y-m-d', 'ends' => 'nullable|date_format:Y-m-d|after_or_equal:starts',
            'rights_ref' => 'nullable|string|max:250',
            'territories' => ['nullable', 'string', 'max:512', 'regex:/^(?:\*|[A-Za-z]{2}(?:,[A-Za-z]{2})*)$/D'],
            'title' => 'required|string|max:100', 'genre' => 'required|in:'.implode(',', self::GENRES), 'synopsis' => 'required|string|max:800']);
        if (isset($data['territories'])) {
            $data['territories'] = strtoupper($data['territories']);
        }

        return $data;
    }

    public function create(Request $r): RedirectResponse
    {
        $id = DB::table('shows')->insertGetId($this->details($r) + ['owner_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return redirect('/creator/series/'.$id)->with('notice', 'Draft created. Add your cover and first episode.');
    }

    public function edit(Request $r, int $id): View
    {
        $show = self::shows()->where('shows.id', $id)->first();
        abort_unless($show && ($show->owner_id === $r->user()->id || $r->user()->can('admin')), 404);
        $episodes = DB::table('studio_assets')->where('show_id', $id)->where('position', '>', 0)->orderBy('position')->get(['id', 'label', 'position', 'bytes', 'stream_state']);

        $subtitles = DB::table('captions')->whereIn('asset_id', $episodes->pluck('id'))->get(['asset_id', 'lang'])->groupBy('asset_id');
        $stream = StreamController::enabled();
        $pending = $episodes->first(fn ($episode) => $episode->stream_state !== null && $episode->stream_state !== 'ready');

        return view('editor', compact('show', 'episodes', 'stream', 'pending', 'subtitles'));
    }

    public function save(Request $r, int $id): RedirectResponse
    {
        DB::transaction(function () use ($r, $id) {
            $show = DB::table('shows')->where('owner_id', $r->user()->id)->where('id', $id)->lockForUpdate()->first();
            abort_unless($show, 404);
            abort_unless($show->status === 'draft', 409);
            $assets = DB::table('studio_assets')->where('show_id', $id);
            $last = (int) (clone $assets)->max('position');
            $updates = ['updated_at' => now()];
            switch ($r->input('action')) {
                case 'details':
                    $updates += $this->details($r);
                    break;
                case 'cover':
                case 'episode':
                    $cover = $r->input('action') === 'cover';
                    if (! $cover && (StreamController::enabled() || (clone $assets)->whereNotNull('stream_state')->where('stream_state', '!=', 'ready')->exists())) {
                        throw ValidationException::withMessages(['file' => 'Use the Stream uploader for this episode.']);
                    }
                    if (! $cover && $r->hasFile('parts')) {
                        $r->validate(['parts' => 'required|array|list|min:1|max:7', 'parts.*' => 'required|file|max:1024', 'label' => 'required|string|max:100']);
                        $bytes = '';
                        foreach ($r->file('parts') as $part) {
                            $bytes .= $part->get();
                        }
                        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
                        if ($mime !== 'video/mp4') {
                            throw ValidationException::withMessages(['file' => 'Please choose an MP4 video.']);
                        }
                    } else {
                        $r->validate($cover ? ['file' => 'required|image|mimes:jpg,png,webp|max:1536|dimensions:max_width=5000,max_height=5000'] : ['file' => 'required|file|mimetypes:video/mp4|max:7168', 'label' => 'required|string|max:100']);
                        $file = $r->file('file');
                        $mime = $file->getMimeType();
                        $bytes = $file->get();
                    }
                    if (! $cover && $last >= 30) {
                        throw ValidationException::withMessages(['file' => 'Limit of 30 episodes reached.']);
                    }
                    if ($cover) {
                        (clone $assets)->where('position', 0)->delete();
                    }
                    DB::table('studio_assets')->insert(['show_id' => $id, 'label' => $cover ? 'Cover' : $r->input('label'), 'mime' => $mime, 'position' => $cover ? 0 : $last + 1, 'bytes' => strlen($bytes), 'payload' => base64_encode($bytes)]);
                    break;
                case 'remove':
                    abort_unless($last > 0 && $last === $r->integer('position'), 409);
                    $assets->where('position', $last)->delete();
                    break;
                case 'submit':
                    Release::check($show);
                    if ((clone $assets)->whereNotNull('stream_state')->where('stream_state', '!=', 'ready')->exists()) {
                        throw ValidationException::withMessages(['file' => 'Wait for video processing to finish before submitting.']);
                    }
                    if (! $last || ! $assets->where('position', 0)->exists()) {
                        throw ValidationException::withMessages(['file' => 'Add a cover and at least one episode before submitting.']);
                    }
                    $updates += ['status' => 'review', 'feedback' => null];
                    break;
                default: abort(422);
            }
            DB::table('shows')->where('id', $id)->update($updates);
        });

        return redirect('/creator/series/'.$id)->with('notice', $r->input('action') === 'submit' ? 'Submitted for review.' : 'Changes saved.');
    }

    public function review(Request $r, int $id): RedirectResponse
    {
        $data = $r->validate(['decision' => 'required|in:publish,return,unpublish', 'feedback' => 'required_unless:decision,publish|nullable|string|max:600']);
        $publish = $data['decision'] === 'publish';
        $expected = $data['decision'] === 'unpublish' ? 'published' : 'review';
        if ($publish) {
            $r->validate(['approve_rights' => 'accepted']);
            Release::check(DB::table('shows')->where('id', $id)->where('status', 'review')->firstOrFail());
        }
        $ok = DB::table('shows')->where('id', $id)->where('status', $expected)->update([
            'approved_at' => $publish ? now() : null, 'status' => $publish ? 'published' : 'draft', 'updated_at' => now(), 'published_at' => $publish ? now() : null,
            'feedback' => $publish ? null : $data['feedback'],
        ]);
        abort_unless($ok, 409);

        return redirect('/admin')->with('notice', $publish ? 'Series published to the viewer library.' : 'Returned to the creator as a draft.');
    }

    public function media(Request $r, int $asset): Response
    {
        $info = Release::asset($asset);
        abort_unless($info && ! $info->stream_video && Gate::allows('view-studio-asset', $info), 404);
        $size = $info->bytes;
        $start = 0;
        $end = $size - 1;
        $headers = ['Content-Type' => $info->mime, 'Accept-Ranges' => 'bytes', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($range = $r->header('Range')) {
            if (! preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $m) || ($m[1] === '' && $m[2] === '')) {
                return response('', 416, ['Content-Range' => "bytes */$size"]);
            }
            $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            if ($m[1] !== '' && $m[2] !== '') {
                $end = min($end, (int) $m[2]);
            }
            if ($start > $end) {
                return response('', 416, ['Content-Range' => "bytes */$size"]);
            }
            $headers['Content-Range'] = "bytes $start-$end/$size";
        }
        $length = $end - $start + 1;
        $headers['Content-Length'] = $length;
        $offset = intdiv($start, 3) * 4;
        $slice = (int) ceil(($end + 1) / 3) * 4 - $offset;
        $encoded = DB::table('studio_assets')->where('id', $asset)->selectRaw('substr(payload, ?, ?) as part', [$offset + 1, $slice])->firstOrFail()->part;

        return response(substr(base64_decode($encoded), $start % 3, $length), $range ? 206 : 200, $headers);
    }
}
