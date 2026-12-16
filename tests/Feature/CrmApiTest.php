<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CrmApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_api_requires_a_session(): void
    {
        $this->getJson('/api/boards')->assertUnauthorized();
    }

    public function test_card_accepts_cetak_domisili_brief_option(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'admin',
            'created_at' => now(),
        ]);
        $boardId = DB::table('boards')->insertGetId(['title' => 'Booking', 'created_at' => now()]);
        $listId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Masuk',
            'position' => 0,
        ]);

        $cardId = DB::table('cards')->insertGetId([
            'list_id' => $listId,
            'title' => 'Ari & Nia',
            'data' => json_encode(['pria' => 'Ari', 'wanita' => 'Nia'], JSON_THROW_ON_ERROR),
            'position' => 0,
        ]);

        $this->withSession(['crm_user_id' => $userId, 'crm_token_version' => 0])
            ->withHeader('X-Requested-With', 'crm')
            ->patchJson('/api/cards/'.$cardId, [
                'data' => [
                    'pria' => 'Ari',
                    'wanita' => 'Nia',
                    'brief' => ['cetak_domisili'],
                ],
            ])
            ->assertOk();

        $this->assertSame(
            ['pria' => 'Ari', 'wanita' => 'Nia', 'brief' => ['cetak_domisili']],
            json_decode(DB::table('cards')->where('id', $cardId)->value('data'), true)
        );
    }

    public function test_superadmin_can_log_in_and_create_a_board_with_default_lists(): void
    {
        DB::table('users')->insert([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'superadmin',
            'created_at' => now(),
        ]);

        $this->withHeader('X-Requested-With', 'crm')
            ->postJson('/api/auth/login', [
                'email' => 'admin@example.com',
                'password' => 'password-long',
            ])
            ->assertOk()
            ->assertJson(['email' => 'admin@example.com', 'role' => 'superadmin']);

        $this->withHeader('X-Requested-With', 'crm')
            ->postJson('/api/boards', ['title' => 'Booking'])
            ->assertOk()
            ->assertJsonStructure(['id']);

        $board = $this->getJson('/api/boards/1')->assertOk();
        $board->assertJsonPath('title', 'Booking');
        $board->assertJsonCount(5, 'lists');
        $board->assertJsonPath('lists.0.position', 0);

        $this->withHeader('X-Requested-With', 'crm')
            ->postJson('/api/lists/1/cards', [
                'data' => ['pria' => 'Ari', 'wanita' => 'Nia', 'unexpected' => 'ignored'],
            ])
            ->assertOk()
            ->assertJsonStructure(['id']);

        $this->getJson('/api/boards/1')
            ->assertOk()
            ->assertJsonPath('lists.0.cards.0.position', 0)
            ->assertJsonPath('lists.0.cards.0.title', 'Ari & Nia')
            ->assertJsonPath('lists.0.cards.0.data.pria', 'Ari')
            ->assertJsonMissingPath('lists.0.cards.0.data.unexpected');

        $this->withHeader('X-Requested-With', 'crm')
            ->deleteJson('/api/cards/1')
            ->assertOk();
        $this->getJson('/api/archive')
            ->assertOk()
            ->assertJsonCount(1, 'cards')
            ->assertJsonPath('days', 30);
    }

    public function test_public_booking_parses_text_and_emits_a_realtime_event(): void
    {
        config(['crm.booking_key' => str_repeat('k', 24)]);
        $boardId = DB::table('boards')->insertGetId(['title' => 'Bookings', 'created_at' => now()]);
        $listId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Masuk',
            'position' => 0,
        ]);

        $this->withHeader('x-booking-key', str_repeat('k', 24))
            ->postJson('/api/public/booking', [
                'text' => "Panggilan pria: Ari\nPanggilan wanita: Nia\nTanggal acara: 14 Mei 2027",
            ])
            ->assertOk()
            ->assertJson(['id' => 1]);

        $card = DB::table('cards')->where('list_id', $listId)->first();
        $this->assertSame('Ari & Nia', $card->title);
        $this->assertSame('2027-05-14', json_decode($card->data, true)['tanggal']);
        $this->assertSame(1, DB::table('booking_events')->count());
    }

    public function test_local_event_stream_finishes_without_holding_the_server_worker(): void
    {
        DB::table('users')->insert([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'admin',
            'created_at' => now(),
        ]);

        $this->withSession(['crm_user_id' => 1, 'crm_token_version' => 0])
            ->get('/api/events')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/event-stream; charset=utf-8');
    }

    public function test_mutations_require_the_expected_request_header(): void
    {
        $this->postJson('/api/boards', ['title' => 'Blocked'])
            ->assertForbidden()
            ->assertJson(['error' => 'permintaan ditolak']);
    }

    public function test_move_card_moves_card_to_another_list_and_keeps_its_data(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'admin',
            'created_at' => now(),
        ]);
        $boardId = DB::table('boards')->insertGetId(['title' => 'Booking', 'created_at' => now()]);
        $sourceListId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Masuk',
            'position' => 0,
        ]);
        $targetListId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Desain',
            'position' => 1,
        ]);
        $cardId = DB::table('cards')->insertGetId([
            'list_id' => $sourceListId,
            'title' => 'new',
            'data' => json_encode(['pria' => 'Ari', 'tanggal' => '2027-05-14'], JSON_THROW_ON_ERROR),
            'position' => 0,
        ]);

        $this->withSession(['crm_user_id' => $userId, 'crm_token_version' => 0])
            ->withHeader('X-Requested-With', 'crm')
            ->patchJson('/api/cards/'.$cardId.'/move', [
                'list_id' => $targetListId,
                'position' => 0,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('cards', [
            'id' => $cardId,
            'list_id' => $targetListId,
            'position' => 0,
            'title' => 'new',
        ]);
        $this->assertSame(
            ['pria' => 'Ari', 'tanggal' => '2027-05-14'],
            json_decode(DB::table('cards')->where('id', $cardId)->value('data'), true)
        );
    }

    public function test_transfer_card_data_merges_source_fields_and_archives_the_source_card(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'admin',
            'created_at' => now(),
        ]);
        $boardId = DB::table('boards')->insertGetId(['title' => 'Booking', 'created_at' => now()]);
        $sourceListId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Customer Masuk',
            'position' => 0,
        ]);
        $targetListId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Process',
            'position' => 1,
        ]);
        $sourceId = DB::table('cards')->insertGetId([
            'list_id' => $sourceListId,
            'title' => 'Sumber',
            'data' => json_encode(['pria' => 'Ari', 'tanggal' => '2027-05-14'], JSON_THROW_ON_ERROR),
            'position' => 0,
        ]);
        $targetId = DB::table('cards')->insertGetId([
            'list_id' => $targetListId,
            'title' => 'Tujuan',
            'data' => json_encode(['pria' => 'Budi', 'tema' => 'Pastel'], JSON_THROW_ON_ERROR),
            'position' => 0,
        ]);

        $this->withSession(['crm_user_id' => $userId, 'crm_token_version' => 0])
            ->withHeader('X-Requested-With', 'crm')
            ->patchJson('/api/cards/'.$sourceId.'/transfer-data', ['target_id' => $targetId])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(
            ['pria' => 'Ari', 'tanggal' => '2027-05-14', 'tema' => 'Pastel'],
            json_decode(DB::table('cards')->where('id', $targetId)->value('data'), true)
        );
        $this->assertDatabaseMissing('cards', ['id' => $sourceId, 'deleted_at' => null]);
        $this->assertDatabaseHas('card_activity', [
            'card_id' => $targetId,
            'act' => 'menerima data booking dari Sumber',
        ]);
    }

    public function test_transfer_card_data_returns_422_for_another_board_without_changing_cards(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'admin',
            'created_at' => now(),
        ]);
        $sourceBoardId = DB::table('boards')->insertGetId(['title' => 'Board A', 'created_at' => now()]);
        $targetBoardId = DB::table('boards')->insertGetId(['title' => 'Board B', 'created_at' => now()]);
        $sourceListId = DB::table('lists')->insertGetId([
            'board_id' => $sourceBoardId,
            'title' => 'Masuk',
            'position' => 0,
        ]);
        $targetListId = DB::table('lists')->insertGetId([
            'board_id' => $targetBoardId,
            'title' => 'Masuk',
            'position' => 0,
        ]);
        $sourceId = DB::table('cards')->insertGetId([
            'list_id' => $sourceListId,
            'title' => 'Sumber',
            'data' => json_encode(['pria' => 'Ari'], JSON_THROW_ON_ERROR),
            'position' => 0,
        ]);
        $targetId = DB::table('cards')->insertGetId([
            'list_id' => $targetListId,
            'title' => 'Tujuan',
            'data' => json_encode(['tema' => 'Pastel'], JSON_THROW_ON_ERROR),
            'position' => 0,
        ]);

        $this->withSession(['crm_user_id' => $userId, 'crm_token_version' => 0])
            ->withHeader('X-Requested-With', 'crm')
            ->patchJson('/api/cards/'.$sourceId.'/transfer-data', ['target_id' => $targetId])
            ->assertUnprocessable()
            ->assertJson(['error' => 'kartu tujuan harus berada di board yang sama']);

        $this->assertSame(
            ['pria' => 'Ari'],
            json_decode(DB::table('cards')->where('id', $sourceId)->value('data'), true)
        );
        $this->assertSame(
            ['tema' => 'Pastel'],
            json_decode(DB::table('cards')->where('id', $targetId)->value('data'), true)
        );
        $this->assertDatabaseHas('cards', ['id' => $sourceId, 'deleted_at' => null]);
        $this->assertDatabaseMissing('card_activity', ['card_id' => $targetId]);
    }

    public function test_transfer_card_data_returns_422_when_source_has_no_booking_data(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'admin@example.com',
            'password_hash' => Hash::make('password-long'),
            'name' => 'Admin',
            'role' => 'admin',
            'created_at' => now(),
        ]);
        $boardId = DB::table('boards')->insertGetId(['title' => 'Booking', 'created_at' => now()]);
        $listId = DB::table('lists')->insertGetId([
            'board_id' => $boardId,
            'title' => 'Customer Masuk',
            'position' => 0,
        ]);
        $sourceId = DB::table('cards')->insertGetId([
            'list_id' => $listId,
            'title' => 'Sumber',
            'data' => '{}',
            'position' => 0,
        ]);
        $targetId = DB::table('cards')->insertGetId([
            'list_id' => $listId,
            'title' => 'Tujuan',
            'data' => '{}',
            'position' => 1,
        ]);

        $this->withSession(['crm_user_id' => $userId, 'crm_token_version' => 0])
            ->withHeader('X-Requested-With', 'crm')
            ->patchJson('/api/cards/'.$sourceId.'/transfer-data', ['target_id' => $targetId])
            ->assertUnprocessable()
            ->assertJson(['error' => 'kartu sumber tidak memiliki data booking']);

        $this->assertDatabaseHas('cards', ['id' => $sourceId, 'deleted_at' => null]);
        $this->assertDatabaseMissing('card_activity', ['card_id' => $sourceId]);
    }

    public function test_transfer_card_data_requires_an_authenticated_session(): void
    {
        $this->withHeader('X-Requested-With', 'crm')
            ->patchJson('/api/cards/1/transfer-data', ['target_id' => 2])
            ->assertUnauthorized();
    }
}
