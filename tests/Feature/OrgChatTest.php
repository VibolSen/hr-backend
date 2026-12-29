<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OrgChatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrgChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(OrgChatSeeder::class);
    }

    public function test_users_can_list_channels_send_messages_and_start_direct_messages(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $mgrUser = User::where('email', 'manager@hrm.local')->firstOrFail();
        $hrUser = User::where('email', 'hr@hrm.local')->firstOrFail();

        // 1. Employee lists seeded channels and sends a message in #general
        Sanctum::actingAs($empUser);
        $channelsRes = $this->getJson('/api/v1/chat/channels')->assertOk();
        $generalId = collect($channelsRes->json('data'))->firstWhere('slug', 'general')['id'];

        $msgId = $this->postJson("/api/v1/chat/channels/{$generalId}/messages", [
            'body' => 'Hello everyone from Bopha!',
        ])->assertStatus(201)->json('data.id');

        $this->getJson("/api/v1/chat/channels/{$generalId}/messages")
            ->assertOk()
            ->assertJsonFragment(['body' => 'Hello everyone from Bopha!']);

        // 2. Employee starts a Direct Message with Manager -> Manager sees notification, HR cannot read private DM (403)
        $dmId = $this->postJson('/api/v1/chat/direct', ['target_user_id' => $mgrUser->id])
            ->assertStatus(201)
            ->json('data.id');

        $this->postJson("/api/v1/chat/channels/{$dmId}/messages", ['body' => 'Hi manager, quick question!'])
            ->assertStatus(201);

        Sanctum::actingAs($hrUser);
        $this->getJson("/api/v1/chat/channels/{$dmId}/messages")->assertStatus(403);

        Sanctum::actingAs($mgrUser);
        $this->getJson("/api/v1/chat/channels/{$dmId}/messages")
            ->assertOk()
            ->assertJsonFragment(['body' => 'Hi manager, quick question!']);

        // 3. Employee can delete own message, cannot create company channel (403)
        Sanctum::actingAs($empUser);
        $this->deleteJson("/api/v1/chat/messages/{$msgId}")->assertOk();
        $this->postJson('/api/v1/chat/channels', ['name' => 'Secret Channel'])->assertStatus(403);
    }
}
