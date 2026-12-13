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
}
