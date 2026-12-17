<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ApiController extends Controller
{
    private const ARCHIVE_DAYS = 30;

    private const MIN_PASS = 10;

    private const ROLES = ['admin', 'superadmin'];

    private const COLORS = ['biru', 'pink', 'merah', 'oranye', 'hijau'];

    private const BRIEF = ['custom_frame', 'addon_frame', 'upgrade_banner', 'addon_banner', 'addon_qr', 'collab', 'free', 'luar_negeri', 'belum_lunas', 'cetak_domisili'];

    private const FIELDS = [
        'pria' => 100, 'wanita' => 100, 'urutan' => 200, 'tanggal' => 20, 'paket' => 50,
        'cetak' => 10, 'tema' => 100, 'frame' => 200, 'qr' => 100, 'warna' => 30,
        'addon' => 300, 'catatan' => 3000, 'catatan_khusus' => 3000, 'penerima' => 150, 'hp' => 40,
        'alamat' => 1000, 'email' => 190,
    ];

    private static ?string $dummyPasswordHash = null;

    public function health()
    {
        return response()->json(['ok' => true, 'v' => 'laravel']);
    }

    public function login(Request $request)
    {
        $email = strtolower($this->cleanText($request->input('email'), 190));
        $lockKey = 'crm-login:'.hash('sha256', (string) $request->ip().'|'.$email);

        if ((int) Cache::get($lockKey, 0) >= 5) {
            return $this->bad('terlalu banyak percobaan gagal, coba lagi sekitar 15 menit', 429);
        }

        $user = DB::table('users')->where('email', $email)->first();
        $password = (string) $request->input('password', '');
        $hash = $user?->password_hash ?? (self::$dummyPasswordHash ??= Hash::make('unused dummy login password'));
        $valid = Hash::check($password, $hash);

        if (! $user || ! $valid) {
            Cache::add($lockKey, 0, now()->addMinutes(15));
            $failures = (int) Cache::increment($lockKey);
            Cache::put($lockKey, $failures, now()->addMinutes(15));
            $this->writeAudit($request, 'login_gagal', $email, null);

            return $this->bad('email atau password salah', 401);
        }

        Cache::forget($lockKey);
        $request->session()->regenerate();
        $request->session()->put([
            'crm_user_id' => (int) $user->id,
            'crm_token_version' => (int) $user->token_version,
        ]);
        $this->writeAudit($request, 'login', '', $user);

        return response()->json([
            'email' => $user->email,
            'name' => $user->name ?? '',
            'role' => $user->role,
        ]);
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->ok();
    }

    public function me(Request $request)
    {
        $user = $this->user($request);

        return response()->json([
            'id' => (int) $user->id,
            'email' => $user->email,
            'name' => $user->name ?? '',
            'role' => $user->role,
        ]);
    }

    public function events(Request $request): StreamedResponse
    {
        $lastId = max(0, (int) $request->header('Last-Event-ID', $request->query('lastEventId', 0)));
        $local = app()->environment('local', 'testing');

        return response()->stream(function () use ($lastId, $local): void {
            set_time_limit(0);
            $cursor = $lastId;
            $lastPing = time();
            echo "retry: 5000\n";
            echo ": ok\n\n";
            flush();

            if ($local) {
                $events = DB::table('booking_events')
                    ->where('id', '>', $cursor)
                    ->orderBy('id')
                    ->limit(100)
                    ->get();
                foreach ($events as $event) {
                    echo 'id: '.$event->id."\n";
                    echo "event: booking\n";
                    echo 'data: '.$event->payload."\n\n";
                }
                flush();

                return;
            }

            while (! connection_aborted()) {
                $events = DB::table('booking_events')
                    ->where('id', '>', $cursor)
                    ->orderBy('id')
                    ->limit(100)
                    ->get();

                foreach ($events as $event) {
                    echo 'id: '.$event->id."\n";
                    echo "event: booking\n";
                    echo 'data: '.$event->payload."\n\n";
                    $cursor = (int) $event->id;
                }

                if ($events->isNotEmpty()) {
                    flush();
                }

                if (time() - $lastPing >= 25) {
                    echo ": ping\n\n";
                    flush();
                    $lastPing = time();
                }

                usleep(1_000_000);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function bookingOptions()
    {
        return response('', 204);
    }

    public function booking(Request $request)
    {
        $key = (string) config('crm.booking_key');
        if (strlen($key) < 24 || str_starts_with($key, 'ganti')) {
            return $this->bad('booking dari website belum diaktifkan', 503);
        }
        if (! hash_equals($key, (string) $request->header('x-booking-key', ''))) {
            return $this->bad('key salah', 401);
        }

        $data = $request->input('data');
        if (! is_array($data)) {
            $text = mb_substr((string) $request->input('text', ''), 0, 10000);
            $data = $text === '' ? [] : $this->parseBooking($text);
        }
        $data = $this->cleanData($data);
        $title = $this->cleanTitle($request->input('title'))
            ?: $this->cleanTitle($this->titleOf($data))
            ?: 'Booking baru';

        $listId = config('crm.booking_list_id');
        if ($listId) {
            $list = DB::table('lists')->where('id', $listId)->whereNull('deleted_at')->first();
        } else {
            $list = DB::table('lists as l')
                ->join('boards as b', 'b.id', '=', 'l.board_id')
                ->whereNull('l.deleted_at')
                ->orderBy('b.id')
                ->orderBy('l.position')
                ->select('l.*')
                ->first();
        }

        if (! $list) {
            return $this->bad('belum ada board');
        }

        $maxPosition = DB::table('cards')->where('list_id', $list->id)->whereNull('deleted_at')->max('position');
        $position = $maxPosition === null ? 0 : (int) $maxPosition + 1;
        $id = DB::table('cards')->insertGetId([
            'list_id' => $list->id,
            'title' => $title,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'position' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = ['id' => $id, 'title' => $title, 'list_id' => (int) $list->id, 'board_id' => (int) $list->board_id];
        DB::table('booking_events')->insert([
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        DB::table('booking_events')->where('created_at', '<', now()->subDay())->delete();
        $this->writeAudit($request, 'booking_masuk', $title, null);

        return response()->json(['id' => $id]);
    }

    public function users()
    {
        return response()->json(DB::table('users')
            ->select('id', 'email', 'name', 'role', 'created_at')
            ->orderBy('id')
            ->get());
    }

    public function createUser(Request $request)
    {
        $email = strtolower($this->cleanText($request->input('email'), 190));
        $role = $request->input('role', 'admin');
        $password = $request->input('password');
        $name = $this->cleanText($request->input('name'), 100);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->bad('format email tidak valid');
        }
        if (! $this->passOk($password)) {
            return $this->bad('password harus '.self::MIN_PASS.' sampai 72 karakter');
        }
        if (! in_array($role, self::ROLES, true)) {
            return $this->bad('role tidak dikenal');
        }
        if (DB::table('users')->where('email', $email)->exists()) {
            return $this->bad('email sudah terdaftar', 409);
        }
        if ($name === '') {
            return $this->bad('nama wajib diisi');
        }

        DB::table('users')->insert([
            'email' => $email,
            'password_hash' => Hash::make($password),
            'name' => $name,
            'role' => $role,
            'created_at' => now(),
        ]);
        $request->attributes->set('audit_detail', $name.' '.$email.' ('.$role.')');

        return $this->ok();
    }

    public function updateUser(Request $request, int $id)
    {
        $target = DB::table('users')->where('id', $id)->first();
        if (! $target) {
            return $this->bad('akun tidak ada', 404);
        }

        $email = $request->input('email') ? strtolower($this->cleanText($request->input('email'), 190)) : null;
        $role = $request->input('role') ?: null;
        $password = $request->input('password') ?: null;
        if ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->bad('format email tidak valid');
        }
        if ($role && ! in_array($role, self::ROLES, true)) {
            return $this->bad('role tidak dikenal');
        }
        if ($password && ! $this->passOk($password)) {
            return $this->bad('password harus '.self::MIN_PASS.' sampai 72 karakter');
        }
        if ($role && $role !== 'superadmin' && $this->isLastSuperadmin($id)) {
            return $this->bad('minimal harus ada satu superadmin');
        }
        if ($email && DB::table('users')->where('email', $email)->where('id', '<>', $id)->exists()) {
            return $this->bad('email sudah dipakai akun lain', 409);
        }

        $name = $request->input('name') === null ? null : $this->cleanText($request->input('name'), 100);
        $changes = [];
        if ($email !== null) {
            $changes['email'] = $email;
        }
        if ($name !== null) {
            $changes['name'] = $name;
        }
        if ($role !== null) {
            $changes['role'] = $role;
        }
        if ($password) {
            $changes['password_hash'] = Hash::make($password);
            $changes['token_version'] = DB::raw('token_version + 1');
        }
        if ($changes !== []) {
            DB::table('users')->where('id', $id)->update($changes);
        }

        if ($password && $id === (int) $this->user($request)->id) {
            $version = DB::table('users')->where('id', $id)->value('token_version');
            $request->session()->put('crm_token_version', (int) $version);
        }

        $request->attributes->set(
            'audit_detail',
            $target->email.($role ? ' role '.$role : '').($password ? ' password diganti' : '')
        );

        return $this->ok();
    }

    public function deleteUser(Request $request, int $id)
    {
        if ($id === (int) $this->user($request)->id) {
            return $this->bad('tidak bisa menghapus akun sendiri');
        }
        if ($this->isLastSuperadmin($id)) {
            return $this->bad('minimal harus ada satu superadmin');
        }

        $target = DB::table('users')->where('id', $id)->first();
        if (! $target) {
            return $this->bad('akun tidak ada', 404);
        }

        DB::table('users')->where('id', $id)->delete();
        $request->attributes->set('audit_detail', $target->email);

        return $this->ok();
    }

    public function changePassword(Request $request)
    {
        $user = $this->user($request);
        $current = (string) $request->input('current', '');
        $next = $request->input('next');
        $record = DB::table('users')->where('id', $user->id)->first();

        if (! $record || ! Hash::check($current, $record->password_hash)) {
            return $this->bad('password lama salah');
        }
        if (! $this->passOk($next)) {
            return $this->bad('password baru harus '.self::MIN_PASS.' sampai 72 karakter');
        }

        DB::table('users')->where('id', $user->id)->update([
            'password_hash' => Hash::make($next),
            'token_version' => DB::raw('token_version + 1'),
        ]);
        $version = DB::table('users')->where('id', $user->id)->value('token_version');
        $request->session()->put('crm_token_version', (int) $version);

        return $this->ok();
    }

    public function auditLog()
    {
        return response()->json(DB::table('audit_log')
            ->select('id', 'email', 'action', 'detail', 'ip', 'created_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get());
    }

    public function auditExport(Request $request)
    {
        $request->attributes->set(
            'audit_detail',
            'baris: '.((int) $request->input('count', 0)).', bulan: '.$this->cleanText($request->input('month'), 7)
        );

        return $this->ok();
    }

    public function boards()
    {
        return response()->json(DB::table('boards')->orderByDesc('id')->get());
    }

    public function createBoard(Request $request)
    {
        $title = $this->cleanTitle($request->input('title'));
        if ($title === '') {
            return $this->bad('nama board wajib diisi');
        }

        $names = ['Customer Masuk', 'Customer Process Page', 'Customer Acc Page', 'Customer Proses Cetak', 'Customer Selesai'];
        $id = DB::transaction(function () use ($title, $names): int {
            $boardId = DB::table('boards')->insertGetId(['title' => $title, 'created_at' => now()]);
            foreach ($names as $position => $name) {
                DB::table('lists')->insert([
                    'board_id' => $boardId,
                    'title' => $name,
                    'position' => $position,
                    'is_done' => $position === count($names) - 1,
                ]);
            }

            return (int) $boardId;
        });
        $request->attributes->set('audit_detail', $title);

        return response()->json(['id' => $id]);
    }

    public function updateBoard(Request $request, int $id)
    {
        $changes = [];
        $title = $this->cleanTitle($request->input('title'));
        if ($title !== '') {
            $changes['title'] = $title;
        }
        if ($request->input('no_follow') !== null) {
            $changes['no_follow'] = (bool) $request->input('no_follow');
        }
        if ($changes !== []) {
            DB::table('boards')->where('id', $id)->update($changes);
        }

        return $this->ok();
    }

    public function deleteBoard(Request $request, int $id)
    {
        $board = DB::table('boards')->where('id', $id)->first();
        if (! $board) {
            return $this->bad('board tidak ada', 404);
        }
        DB::table('boards')->where('id', $id)->delete();
        $request->attributes->set('audit_detail', 'board: '.$board->title);

        return $this->ok();
    }

    public function board(int $id)
    {
        $board = DB::table('boards')->where('id', $id)->first();
        if (! $board) {
            return $this->bad('board tidak ada', 404);
        }

        $lists = DB::table('lists')
            ->where('board_id', $id)
            ->whereNull('deleted_at')
            ->orderBy('position')
            ->get();
        $cards = DB::table('cards as c')
            ->join('lists as l', 'l.id', '=', 'c.list_id')
            ->where('l.board_id', $id)
            ->whereNull('l.deleted_at')
            ->whereNull('c.deleted_at')
            ->select('c.*')
            ->orderBy('c.position')
            ->get();
        $labels = DB::table('card_labels as cl')
            ->join('cards as c', 'c.id', '=', 'cl.card_id')
            ->join('lists as l', 'l.id', '=', 'c.list_id')
            ->where('l.board_id', $id)
            ->whereNull('l.deleted_at')
            ->whereNull('c.deleted_at')
            ->select('cl.*')
            ->orderBy('cl.position')
            ->orderBy('cl.id')
            ->get()
            ->groupBy('card_id');

        $board->lists = $lists->map(function ($list) use ($cards, $labels) {
            $list->cards = $cards->where('list_id', $list->id)->map(function ($card) use ($labels) {
                $card->data = $this->parseJson($card->data);
                $card->labels = $labels->get($card->id, collect())->values();

                return $card;
            })->values();

            return $list;
        })->values();

        return response()->json($board);
    }

    public function createList(Request $request, int $id)
    {
        $title = $this->cleanTitle($request->input('title'));
        if ($title === '') {
            return $this->bad('nama list wajib diisi');
        }
        if (! DB::table('boards')->where('id', $id)->exists()) {
            return $this->bad('board tidak ada', 404);
        }

        $maxPosition = DB::table('lists')->where('board_id', $id)->whereNull('deleted_at')->max('position');
        $position = $maxPosition === null ? 0 : (int) $maxPosition + 1;
        $listId = DB::table('lists')->insertGetId([
            'board_id' => $id,
            'title' => $title,
            'position' => $position,
        ]);
        $request->attributes->set('audit_detail', $title);

        return response()->json(['id' => $listId]);
    }

    public function updateList(Request $request, int $id)
    {
        $changes = [];
        $title = $this->cleanTitle($request->input('title'));
        if ($title !== '') {
            $changes['title'] = $title;
        }
        if ($request->input('is_done') !== null) {
            $changes['is_done'] = (bool) $request->input('is_done');
        }
        if ($changes !== []) {
            DB::table('lists')->where('id', $id)->whereNull('deleted_at')->update($changes);
        }

        return $this->ok();
    }

    public function archiveList(Request $request, int $id)
    {
        $list = DB::table('lists')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $list) {
            return $this->bad('list tidak ada', 404);
        }
        DB::table('lists')->where('id', $id)->update(['deleted_at' => now()]);
        $request->attributes->set('audit_detail', 'arsip list: '.$list->title);

        return $this->ok();
    }

    public function restoreList(Request $request, int $id): JsonResponse
    {
        $this->purgeExpiredArchive();

        $list = DB::transaction(function () use ($id): ?object {
            $list = DB::table('lists')->where('id', $id)->whereNotNull('deleted_at')->lockForUpdate()->first();
            if (! $list) {
                return null;
            }

            $maxPosition = DB::table('lists')
                ->where('board_id', $list->board_id)
                ->whereNull('deleted_at')
                ->max('position');

            DB::table('lists')->where('id', $id)->update([
                'deleted_at' => null,
                'position' => $maxPosition === null ? 0 : (int) $maxPosition + 1,
            ]);

            return $list;
        });

        if (! $list) {
            return $this->bad('arsip list tidak ditemukan', 404);
        }

        $request->attributes->set('audit_detail', 'memulihkan list dari arsip: '.$list->title);

        return $this->ok();
    }

    public function moveList(Request $request, int $id)
    {
        $list = DB::table('lists')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $list) {
            return $this->bad('list tidak ada', 404);
        }
        $position = max(0, (int) $request->input('position', 0));

        DB::transaction(function () use ($list, $id, $position): void {
            $ids = DB::table('lists')
                ->where('board_id', $list->board_id)
                ->whereNull('deleted_at')
                ->where('id', '<>', $id)
                ->orderBy('position')
                ->pluck('id')
                ->all();
            array_splice($ids, min($position, count($ids)), 0, [$id]);
            foreach ($ids as $index => $listId) {
                DB::table('lists')->where('id', $listId)->update(['position' => $index]);
            }
        });

        return $this->ok();
    }

    public function createCard(Request $request, int $id)
    {
        $data = $this->cleanData($request->input('data', []));
        $title = $this->cleanTitle($request->input('title')) ?: $this->cleanTitle($this->titleOf($data));
        if ($title === '') {
            return $this->bad('judul kartu wajib diisi');
        }
        $list = DB::table('lists')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $list) {
            return $this->bad('list tidak ada', 404);
        }

        $maxPosition = DB::table('cards')->where('list_id', $id)->whereNull('deleted_at')->max('position');
        $position = $maxPosition === null ? 0 : (int) $maxPosition + 1;
        $cardId = DB::table('cards')->insertGetId([
            'list_id' => $id,
            'title' => $title,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'position' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->logCard((int) $cardId, $request, 'membuat kartu');
        $request->attributes->set('audit_detail', $title);

        return response()->json(['id' => $cardId]);
    }

    public function updateCard(Request $request, int $id)
    {
        $card = DB::table('cards')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $card) {
            return $this->bad('kartu tidak ada', 404);
        }
        $changes = ['updated_at' => now()];
        $title = $this->cleanTitle($request->input('title'));
        if ($title !== '') {
            $changes['title'] = $title;
        }
        if ($request->input('description') !== null) {
            $changes['description'] = $this->cleanText($request->input('description'), 5000);
        }
        if ($request->input('data') !== null) {
            $changes['data'] = json_encode($this->cleanData($request->input('data')), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        DB::table('cards')->where('id', $id)->update($changes);
        $this->logCard($id, $request, 'mengedit data');

        return $this->ok();
    }

    public function archiveCard(Request $request, int $id)
    {
        $card = DB::table('cards as c')
            ->join('lists as l', 'l.id', '=', 'c.list_id')
            ->where('c.id', $id)
            ->whereNull('c.deleted_at')
            ->whereNull('l.deleted_at')
            ->select('c.title')
            ->first();
        if (! $card) {
            return $this->bad('kartu tidak ada', 404);
        }

        DB::table('cards')->where('id', $id)->update(['deleted_at' => now()]);
        $this->logCard($id, $request, 'memindahkan kartu ke arsip');
        $request->attributes->set('audit_detail', 'arsip kartu: '.$card->title);

        return $this->ok();
    }

    public function restoreCard(Request $request, int $id): JsonResponse
    {
        $this->purgeExpiredArchive();

        $result = DB::transaction(function () use ($id, $request): array {
            $card = DB::table('cards')->where('id', $id)->whereNotNull('deleted_at')->lockForUpdate()->first();
            if (! $card) {
                return ['status' => 'missing'];
            }

            $list = DB::table('lists')->where('id', $card->list_id)->lockForUpdate()->first();
            if (! $list || $list->deleted_at !== null) {
                return ['status' => 'list_archived'];
            }

            $maxPosition = DB::table('cards')
                ->where('list_id', $card->list_id)
                ->whereNull('deleted_at')
                ->max('position');

            DB::table('cards')->where('id', $id)->update([
                'deleted_at' => null,
                'position' => $maxPosition === null ? 0 : (int) $maxPosition + 1,
            ]);
            $this->logCard($id, $request, 'memulihkan kartu dari arsip');

            return ['status' => 'restored', 'title' => $card->title];
        });

        if ($result['status'] === 'missing') {
            return $this->bad('arsip kartu tidak ditemukan', 404);
        }
        if ($result['status'] === 'list_archived') {
            return $this->bad('pulihkan list terlebih dahulu sebelum kartu', 409);
        }

        $request->attributes->set('audit_detail', 'memulihkan kartu dari arsip: '.$result['title']);

        return $this->ok();
    }

    public function moveCard(Request $request, int $id)
    {
        $card = DB::table('cards')->where('id', $id)->whereNull('deleted_at')->first();
        $targetListId = (int) $request->input('list_id', 0);
        $target = DB::table('lists')->where('id', $targetListId)->whereNull('deleted_at')->first();
        if (! $card || ! $target) {
            return $this->bad('kartu atau list tidak ada', 404);
        }

        $position = max(0, (int) $request->input('position', 0));
        DB::transaction(function () use ($card, $targetListId, $position): void {
            $ids = DB::table('cards')
                ->where('list_id', $targetListId)
                ->whereNull('deleted_at')
                ->where('id', '<>', $card->id)
                ->orderBy('position')
                ->pluck('id')
                ->all();
            array_splice($ids, min($position, count($ids)), 0, [(int) $card->id]);
            foreach ($ids as $index => $cardId) {
                DB::table('cards')->where('id', $cardId)->update([
                    'list_id' => $targetListId,
                    'position' => $index,
                ]);
            }

            if ((int) $card->list_id !== $targetListId) {
                $oldIds = DB::table('cards')
                    ->where('list_id', $card->list_id)
                    ->whereNull('deleted_at')
                    ->orderBy('position')
                    ->pluck('id')
                    ->all();
                foreach ($oldIds as $index => $cardId) {
                    DB::table('cards')->where('id', $cardId)->update(['position' => $index]);
                }
            }
            DB::table('cards')->where('id', $card->id)->update(['updated_at' => now()]);
        });

        $this->logCard((int) $card->id, $request, 'memindahkan ke '.$target->title);

        return $this->ok();
    }

    public function transferCardData(Request $request, int $id)
    {
        $targetId = filter_var($request->input('target_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($targetId === false) {
            return $this->bad('kartu tujuan tidak valid', 422);
        }
        if ($targetId === $id) {
            return $this->bad('kartu tujuan harus berbeda', 422);
        }

        return DB::transaction(function () use ($request, $id, $targetId) {
            $cards = DB::table('cards as c')
                ->join('lists as l', 'l.id', '=', 'c.list_id')
                ->whereIn('c.id', [$id, $targetId])
                ->whereNull('c.deleted_at')
                ->whereNull('l.deleted_at')
                ->select('c.id', 'c.title', 'c.data', 'l.board_id')
                ->orderBy('c.id')
                ->lockForUpdate()
                ->get();
            $source = $cards->firstWhere('id', $id);
            $target = $cards->firstWhere('id', $targetId);

            if (! $source || ! $target) {
                return $this->bad('kartu tidak ada', 404);
            }
            if ((int) $source->board_id !== (int) $target->board_id) {
                return $this->bad('kartu tujuan harus berada di board yang sama', 422);
            }

            $sourceData = $this->parseJson($source->data);
            if ($sourceData === []) {
                return $this->bad('kartu sumber tidak memiliki data booking', 422);
            }

            $targetData = $this->parseJson($target->data);
            $mergedData = $this->cleanData(array_replace($targetData, $sourceData));
            $now = now();

            DB::table('cards')->where('id', $targetId)->update([
                'data' => json_encode($mergedData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
            DB::table('cards')->where('id', $id)->update(['deleted_at' => $now]);
            $this->logCard($targetId, $request, 'menerima data booking dari '.$source->title);
            $this->logCard($id, $request, 'memindahkan data booking ke '.$target->title);
            $request->attributes->set('audit_detail', 'memindahkan data booking dari '.$source->title.' ke '.$target->title);

            return $this->ok();
        });
    }

    public function createLabel(Request $request, int $id)
    {
        $color = $request->input('color', 'biru');
        if (! in_array($color, self::COLORS, true)) {
            return $this->bad('warna tidak valid');
        }
        if (! DB::table('cards')->where('id', $id)->whereNull('deleted_at')->exists()) {
            return $this->bad('kartu tidak ada', 404);
        }

        $maxPosition = DB::table('card_labels')->where('card_id', $id)->max('position');
        $position = $maxPosition === null ? 0 : (int) $maxPosition + 1;
        $labelId = DB::table('card_labels')->insertGetId([
            'card_id' => $id,
            'title' => $this->cleanText($request->input('title'), 100),
            'isi' => $this->cleanText($request->input('isi'), 3000),
            'color' => $color,
            'position' => $position,
        ]);
        $this->logCard($id, $request, 'menambahkan catatan custom');

        return response()->json(['id' => $labelId]);
    }

    public function updateLabel(Request $request, int $id)
    {
        $color = $request->input('color');
        if ($color !== null && ! in_array($color, self::COLORS, true)) {
            return $this->bad('warna tidak valid');
        }

        $changes = [];
        foreach (['title' => 100, 'isi' => 3000] as $field => $max) {
            if ($request->input($field) !== null) {
                $changes[$field] = $this->cleanText($request->input($field), $max);
            }
        }
        if ($color !== null) {
            $changes['color'] = $color;
        }
        if ($changes !== []) {
            DB::table('card_labels')->where('id', $id)->update($changes);
        }
        $cardId = DB::table('card_labels')->where('id', $id)->value('card_id');
        if ($cardId) {
            $this->logCard((int) $cardId, $request, 'mengubah catatan custom');
        }

        return $this->ok();
    }

    public function deleteLabel(Request $request, int $id)
    {
        $cardId = DB::table('card_labels')->where('id', $id)->value('card_id');
        DB::table('card_labels')->where('id', $id)->delete();
        if ($cardId) {
            $this->logCard((int) $cardId, $request, 'menghapus catatan custom');
        }

        return $this->ok();
    }

    public function cardActivity(int $id)
    {
        return response()->json(DB::table('card_activity')
            ->select('actor', 'act', 'created_at')
            ->where('card_id', $id)
            ->orderByDesc('id')
            ->limit(50)
            ->get());
    }

    public function archive()
    {
        $this->purgeExpiredArchive();

        $lists = DB::table('lists as l')
            ->leftJoin('boards as b', 'b.id', '=', 'l.board_id')
            ->leftJoin('cards as c', function ($join): void {
                $join->on('c.list_id', '=', 'l.id')->whereNull('c.deleted_at');
            })
            ->whereNotNull('l.deleted_at')
            ->groupBy('l.id', 'l.board_id', 'b.title', 'l.title', 'l.is_done', 'l.deleted_at')
            ->select('l.id', 'l.board_id', DB::raw("COALESCE(b.title, '') as board_title"), 'l.title', 'l.is_done', 'l.deleted_at', DB::raw('COUNT(c.id) as card_count'))
            ->orderByDesc('l.deleted_at')
            ->get()
            ->map(function ($list) {
                $list->expires_at = Carbon::parse($list->deleted_at)->addDays(self::ARCHIVE_DAYS)->toISOString();

                return $list;
            });

        $cards = DB::table('cards as c')
            ->leftJoin('lists as l', 'l.id', '=', 'c.list_id')
            ->leftJoin('boards as b', 'b.id', '=', 'l.board_id')
            ->whereNotNull('c.deleted_at')
            ->select('c.*', DB::raw("COALESCE(l.title, '') as list_title"), DB::raw("COALESCE(b.title, '') as board_title"), 'l.board_id')
            ->orderByDesc('c.deleted_at')
            ->get();
        $labels = $cards->isEmpty()
            ? collect()
            : DB::table('card_labels')
                ->whereIn('card_id', $cards->pluck('id'))
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->groupBy('card_id');
        $cards = $cards->map(function ($card) use ($labels) {
            $card->data = $this->parseJson($card->data);
            $card->labels = $labels->get($card->id, collect())->values();
            $card->expires_at = Carbon::parse($card->deleted_at)->addDays(self::ARCHIVE_DAYS)->toISOString();

            return $card;
        });

        return response()->json([
            'now' => now()->toISOString(),
            'days' => self::ARCHIVE_DAYS,
            'lists' => $lists,
            'cards' => $cards,
        ]);
    }

    public function archivedList(int $id)
    {
        $this->purgeExpiredArchive();
        $list = DB::table('lists as l')
            ->leftJoin('boards as b', 'b.id', '=', 'l.board_id')
            ->where('l.id', $id)
            ->whereNotNull('l.deleted_at')
            ->select('l.id', 'l.board_id', DB::raw("COALESCE(b.title, '') as board_title"), 'l.title', 'l.is_done', 'l.deleted_at')
            ->first();
        if (! $list) {
            return $this->bad('arsip list tidak ditemukan', 404);
        }
        $list->expires_at = Carbon::parse($list->deleted_at)->addDays(self::ARCHIVE_DAYS)->toISOString();

        $cards = DB::table('cards')
            ->where('list_id', $id)
            ->whereNull('deleted_at')
            ->orderBy('position')
            ->get();
        $labels = $cards->isEmpty()
            ? collect()
            : DB::table('card_labels')
                ->whereIn('card_id', $cards->pluck('id'))
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->groupBy('card_id');
        $list->cards = $cards->map(function ($card) use ($labels) {
            $card->data = $this->parseJson($card->data);
            $card->labels = $labels->get($card->id, collect())->values();

            return $card;
        })->values();

        return response()->json([
            'now' => now()->toISOString(),
            'days' => self::ARCHIVE_DAYS,
            'list' => $list,
        ]);
    }

    private function user(Request $request): object
    {
        return $request->attributes->get('crmUser');
    }

    private function ok()
    {
        return response()->json(['ok' => true]);
    }

    private function bad(string $message, int $status = 400)
    {
        return response()->json(['error' => $message], $status);
    }

    private function cleanText(mixed $value, int $max): string
    {
        return mb_substr(trim(is_scalar($value) ? (string) $value : ''), 0, $max);
    }

    private function cleanTitle(mixed $value): string
    {
        return $this->cleanText($value, 190);
    }

    private function cleanData(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return [];
        }

        $data = [];
        foreach (self::FIELDS as $field => $max) {
            $text = $this->cleanText($value[$field] ?? '', $max);
            if ($text !== '') {
                $data[$field] = $text;
            }
        }
        if (isset($value['brief']) && is_array($value['brief'])) {
            $brief = array_values(array_unique(array_filter(
                array_map(fn ($item) => (string) $item, $value['brief']),
                fn ($item) => in_array($item, self::BRIEF, true)
            )));
            if ($brief !== []) {
                $data['brief'] = $brief;
            }
        }

        return $data;
    }

    private function parseJson(?string $value): array
    {
        $decoded = $value ? json_decode($value, true) : [];

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : [];
    }

    private function titleOf(array $data): string
    {
        return $data['urutan'] ?? (
            ! empty($data['pria']) && ! empty($data['wanita'])
                ? $data['pria'].' & '.$data['wanita']
                : ''
        );
    }

    private function passOk(mixed $password): bool
    {
        return is_string($password) && strlen($password) >= self::MIN_PASS && strlen($password) <= 72;
    }

    private function parseBooking(string $text): array
    {
        $map = [
            'pria' => '/pria/', 'wanita' => '/wanita/', 'urutan' => '/urutan/', 'tanggal' => '/tanggal/',
            'paket' => '/paket/', 'cetak' => '/cetak sendiri/', 'tema' => '/tema/', 'frame' => '/frame/',
            'qr' => '/qr/', 'warna' => '/warna/', 'addon' => '/add ?on/', 'catatan_khusus' => '/catatan khusus/',
            'catatan' => '/catatan/',
            'penerima' => '/penerima/', 'hp' => '/\bhp\b|telepon|whatsapp/', 'alamat' => '/alamat/',
            'email' => '/e-?mail/',
        ];
        $data = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $separator = strpos($line, ':');
            if ($separator === false) {
                continue;
            }
            $label = mb_strtolower(trim(substr($line, 0, $separator)));
            $value = trim(substr($line, $separator + 1));
            $value = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $value) ?? $value;
            foreach ($map as $field => $pattern) {
                if (preg_match($pattern, $label) && $value !== '') {
                    $data[$field] = $value;
                    break;
                }
            }
        }

        if (! empty($data['tanggal']) && preg_match('/(\d{1,2})\s+([a-z]+)\s+(\d{4})/i', $data['tanggal'], $match)) {
            $months = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];
            $month = substr(mb_strtolower($match[2]), 0, 3);
            $month = strtr($month, ['may' => 'mei', 'aug' => 'agu', 'oct' => 'okt', 'dec' => 'des']);
            $index = array_search($month, $months, true);
            if ($index !== false) {
                $data['tanggal'] = sprintf('%04d-%02d-%02d', $match[3], $index + 1, $match[1]);
            }
        }
        if (! empty($data['cetak'])) {
            $data['cetak'] = preg_match('/^y/i', $data['cetak']) ? 'Ya' : 'Tidak';
        }

        return $data;
    }

    private function actor(Request $request): string
    {
        $user = $request->attributes->get('crmUser');
        if (! $user) {
            return 'sistem';
        }

        return trim((string) ($user->name ?? '')) !== ''
            ? trim($user->name)
            : explode('@', $user->email)[0];
    }

    private function logCard(int $cardId, Request $request, string $action): void
    {
        $actor = mb_substr($this->actor($request), 0, 100);
        $action = mb_substr($action, 0, 200);

        DB::transaction(function () use ($cardId, $actor, $action): void {
            DB::table('card_activity')->insert([
                'card_id' => $cardId,
                'actor' => $actor,
                'act' => $action,
                'created_at' => now(),
            ]);
            DB::table('cards')->where('id', $cardId)->update([
                'last_actor' => $actor,
                'last_act' => $action,
                'updated_at' => now(),
            ]);
        });
    }

    private function writeAudit(Request $request, string $action, string $detail = '', ?object $user = null): void
    {
        $user ??= $request->attributes->get('crmUser');
        try {
            DB::table('audit_log')->insert([
                'user_id' => $user?->id,
                'email' => $user?->email,
                'action' => $this->cleanText($action, 80),
                'detail' => $this->cleanText($detail, 500),
                'ip' => $this->cleanText($request->ip(), 64),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Gagal mencatat audit.', ['exception' => $exception]);
        }
    }

    private function isLastSuperadmin(int $id): bool
    {
        $targetIsSuperadmin = DB::table('users')
            ->where('id', $id)
            ->where('role', 'superadmin')
            ->exists();

        return $targetIsSuperadmin
            && DB::table('users')->where('role', 'superadmin')->count() <= 1;
    }

    private function purgeExpiredArchive(): void
    {
        $expiry = now()->subDays(self::ARCHIVE_DAYS);
        DB::table('cards')->whereNotNull('deleted_at')->where('deleted_at', '<=', $expiry)->delete();
        DB::table('lists')->whereNotNull('deleted_at')->where('deleted_at', '<=', $expiry)->delete();
    }
}
