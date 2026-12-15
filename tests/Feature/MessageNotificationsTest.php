<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\MessageReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MessageNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function createConversation(?User $owner = null, ?User $renter = null): array
    {
        $owner ??= User::factory()->create();
        $renter ??= User::factory()->create();
        $listing = Listing::create([
            'user_id' => $owner->id,
            'title' => 'Sony A7 IV Kit',
            'brand' => 'Sony',
            'model' => 'A7 IV',
            'category' => 'Camera',
            'pickup_location' => 'Makati City',
            'description' => 'Full-frame mirrorless camera.',
            'condition' => 'mint',
            'price_per_day' => 1500.00,
            'status' => 'available',
        ]);
        $conversation = Conversation::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
        ]);

        return [$owner, $renter, $listing, $conversation];
    }

    private function createNotification(User $recipient, Conversation $conversation): DatabaseNotification
    {
        $recipient->notify(new MessageReceivedNotification(
            $conversation->id,
            'Sender Name',
            $conversation->listing->title,
            'A message preview.',
        ));

        return $recipient->notifications()->latest()->firstOrFail();
    }

    public function test_sending_a_message_notifies_only_the_other_participant_with_context(): void
    {
        [$owner, $renter, $listing, $conversation] = $this->createConversation();

        $this->actingAs($renter)
            ->post(route('messages.store', $conversation), [
                'body' => '  Is this camera available next week?  ',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_id' => $renter->id,
            'body' => 'Is this camera available next week?',
        ]);
        $this->assertCount(0, $renter->notifications()->get());

        $notification = $owner->notifications()->sole();
        $this->assertSame('message', $notification->data['type']);
        $this->assertSame("New message from {$renter->name}", $notification->data['title']);
        $this->assertSame('Is this camera available next week?', $notification->data['message_preview']);
        $this->assertSame(
            "{$listing->title}: Is this camera available next week?",
            $notification->data['message'],
        );
        $this->assertSame($listing->title, $notification->data['listing_title']);
        $this->assertSame($conversation->id, $notification->data['conversation_id']);
        $this->assertSame(route('messages.show', $conversation, false), $notification->data['url']);
        $this->assertNull($notification->read_at);
    }

    public function test_sending_a_message_from_the_owner_notifies_the_renter(): void
    {
        [$owner, $renter, , $conversation] = $this->createConversation();

        $this->actingAs($owner)
            ->post(route('messages.store', $conversation), ['body' => 'Thanks for asking.'])
            ->assertRedirect();

        $this->assertCount(0, $owner->notifications()->get());
        $this->assertSame(
            $owner->name,
            $renter->notifications()->sole()->data['sender_name'],
        );
    }

    public function test_a_participant_cannot_trigger_notifications_by_sending_to_another_conversation(): void
    {
        [$owner, , , $conversation] = $this->createConversation();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->post(route('messages.store', $conversation), ['body' => 'Unauthorized message'])
            ->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_self_recipient_conversations_do_not_generate_message_notifications(): void
    {
        $owner = User::factory()->create();
        [, , , $conversation] = $this->createConversation($owner, $owner);

        $this->actingAs($owner)
            ->post(route('messages.store', $conversation), ['body' => 'A message'])
            ->assertRedirect();

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_authenticated_users_only_see_their_own_notification_history_and_unread_count(): void
    {
        [$owner, $renter, , $conversation] = $this->createConversation();
        $this->createNotification($owner, $conversation);
        $this->createNotification($renter, $conversation);

        $this->actingAs($owner)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('notifications/index')
                ->where('unreadCount', 1)
                ->has('notifications.data', 1)
                ->where('notifications.data.0.title', 'New message from Sender Name')
            );

        $this->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('notificationSummary.unreadCount', 1)
                ->has('notificationSummary.recent', 1)
            );
    }

    public function test_guests_cannot_access_notification_pages_or_actions(): void
    {
        [, , , $conversation] = $this->createConversation();
        $notification = $this->createNotification($conversation->owner, $conversation);

        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->post(route('notifications.read-all'))->assertRedirect(route('login'));
        $this->post(route('notifications.open', $notification->id))->assertRedirect(route('login'));
    }

    public function test_opening_a_notification_marks_it_read_and_another_users_notification_is_not_accessible(): void
    {
        [$owner, $renter, , $conversation] = $this->createConversation();
        $notification = $this->createNotification($owner, $conversation);

        $this->actingAs($owner)
            ->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('messages.show', $conversation));

        $this->assertNotNull($notification->fresh()->read_at);

        $otherNotification = $this->createNotification($renter, $conversation);

        $this->actingAs($owner)
            ->post(route('notifications.open', $otherNotification->id))
            ->assertNotFound();

        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_mark_all_as_read_only_updates_the_authenticated_users_unread_notifications(): void
    {
        [$owner, $renter, , $conversation] = $this->createConversation();
        $ownerNotification = $this->createNotification($owner, $conversation);
        $renterNotification = $this->createNotification($renter, $conversation);
        $ownerNotification->markAsRead();

        $this->actingAs($owner)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertNotNull($ownerNotification->fresh()->read_at);
        $this->assertNull($renterNotification->fresh()->read_at);
    }

    public function test_notification_history_has_an_empty_state_when_no_notifications_exist(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('notifications/index')
                ->where('unreadCount', 0)
                ->has('notifications.data', 0)
            );
    }
}
