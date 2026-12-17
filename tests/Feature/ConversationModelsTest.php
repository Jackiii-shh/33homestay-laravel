<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConversationModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversation_message_and_assigned_user_relationships_work(): void
    {
        $user = User::create([
            'name' => 'Pengelola',
            'email' => 'pengelola@example.test',
            'role' => User::ROLE_PENGELOLA,
            'is_active' => true,
            'password' => 'password',
        ]);

        $conversation = Conversation::create([
            'wa_id' => '6281234567890',
            'customer_name' => 'Tamu',
            'assigned_to' => $user->id,
            'last_message_at' => now(),
        ]);

        $message = $conversation->messages()->create([
            'whatsapp_message_id' => 'wamid.test-1',
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_type' => 'text',
            'message_body' => 'Halo',
            'metadata' => ['source' => 'test'],
        ]);

        $this->assertSame($conversation->id, $message->conversation->id);
        $this->assertSame($message->id, $conversation->messages->first()->id);
        $this->assertSame($user->id, $conversation->assignedUser->id);
        $this->assertSame($conversation->id, $user->assignedConversations->first()->id);
        $this->assertSame(['source' => 'test'], $message->metadata);
    }

    public function test_only_one_non_closed_conversation_per_whatsapp_id_is_allowed(): void
    {
        Conversation::create(['wa_id' => '6281234567890']);

        try {
            Conversation::create([
                'wa_id' => '6281234567890',
                'status' => Conversation::STATUS_PENDING,
            ]);
            $this->fail('A second active conversation for the same WhatsApp ID was created.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversations', 1);
        }

        $closed = Conversation::query()->firstOrFail();
        $closed->update(['status' => Conversation::STATUS_CLOSED]);

        $newActiveConversation = Conversation::create([
            'wa_id' => '6281234567890',
            'status' => Conversation::STATUS_OPEN,
        ]);

        $this->assertDatabaseCount('conversations', 2);
        $this->assertSame(Conversation::STATUS_OPEN, $newActiveConversation->status);
    }

    public function test_whatsapp_message_id_is_unique_when_present_but_may_be_null(): void
    {
        $conversation = Conversation::create(['wa_id' => '6281234567890']);
        $attributes = [
            'conversation_id' => $conversation->id,
            'direction' => Message::DIRECTION_INCOMING,
            'sender_type' => Message::SENDER_CUSTOMER,
            'message_type' => 'text',
            'message_body' => 'Halo',
        ];

        Message::create($attributes);
        Message::create($attributes);
        Message::create($attributes + ['whatsapp_message_id' => 'wamid.unique']);

        try {
            Message::create($attributes + ['whatsapp_message_id' => 'wamid.unique']);
            $this->fail('A duplicate WhatsApp message ID was stored.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 3);
        }
    }
}
