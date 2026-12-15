<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\BookingLifecycleNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', 'Asia/Manila'));
    }

    private function createListing(User $owner, array $overrides = []): Listing
    {
        return Listing::create(array_merge([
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
        ], $overrides));
    }

    private function establishTwoWayConversation(Listing $listing, User $renter): void
    {
        $conversation = Conversation::create([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
        ]);
        $conversation->messages()->create([
            'sender_id' => $renter->id,
            'body' => 'Is this available?',
        ]);
        $conversation->messages()->create([
            'sender_id' => $listing->user_id,
            'body' => 'Yes, it is.',
        ]);
    }

    private function createBooking(Listing $listing, User $renter, array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_PENDING,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
        ], $overrides));
    }

    public function test_successful_rental_request_notifies_only_the_listing_owner(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);

        $this->actingAs($renter)
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
            ])
            ->assertRedirect(route('listings.show', $listing));

        $booking = Booking::firstOrFail();
        $notification = $owner->notifications()->sole();

        $this->assertCount(0, $renter->notifications()->get());
        $this->assertSame(BookingLifecycleNotification::TYPE_REQUESTED, $notification->data['type']);
        $this->assertSame('New rental request', $notification->data['title']);
        $this->assertSame(
            "{$renter->name} requested {$listing->title} (Booking #{$booking->id}).",
            $notification->data['message'],
        );
        $this->assertSame($listing->title, $notification->data['listing_title']);
        $this->assertSame($booking->id, $notification->data['booking_id']);
        $this->assertSame('Booking #'.$booking->id, $notification->data['booking_reference']);
        $this->assertSame(route('bookings.incoming', [], false), $notification->data['url']);

        $this->actingAs($owner)
            ->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_invalid_or_overlapping_rental_requests_do_not_notify_the_owner(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $otherRenter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);

        $this->actingAs($renter)
            ->from(route('listings.show', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-13',
                'end_date' => '2026-12-22',
            ])
            ->assertSessionHasErrors('start_date');

        $this->createBooking($listing, $otherRenter, [
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $this->actingAs($renter)
            ->from(route('listings.show', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
            ])
            ->assertSessionHasErrors('start_date');

        $this->assertCount(0, $owner->notifications()->get());
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_acceptance_notifies_the_renter_after_the_booking_is_accepted(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $notification = $renter->notifications()->sole();
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);
        $this->assertSame(BookingLifecycleNotification::TYPE_ACCEPTED, $notification->data['type']);
        $this->assertSame('Booking accepted', $notification->data['title']);
        $this->assertSame(
            "The owner accepted your request for {$listing->title} (Booking #{$booking->id}).",
            $notification->data['message'],
        );
        $this->assertSame(route('bookings.index', [], false), $notification->data['url']);
        $this->assertCount(0, $owner->notifications()->get());
    }

    public function test_failed_acceptance_does_not_notify_the_renter(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $otherRenter = User::factory()->create();
        $listing = $this->createListing($owner);
        $accepted = $this->createBooking($listing, $otherRenter, [
            'status' => Booking::STATUS_ACCEPTED,
        ]);
        $conflicting = $this->createBooking($listing, $renter);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $conflicting))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_PENDING, $conflicting->fresh()->status);
        $this->assertCount(0, $renter->notifications()->get());

        $expiredDates = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-15',
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $expiredDates))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_CANCELLED, $expiredDates->fresh()->status);
        $this->assertCount(0, $renter->notifications()->get());

        $this->actingAs($renter)
            ->post(route('bookings.accept', $conflicting))
            ->assertForbidden();

        $this->assertCount(0, $renter->notifications()->get());
    }

    public function test_successful_decline_notifies_the_renter_but_invalid_decline_does_not(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($owner)
            ->post(route('bookings.decline', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $notification = $renter->notifications()->sole();
        $this->assertSame(Booking::STATUS_DECLINED, $booking->fresh()->status);
        $this->assertSame(BookingLifecycleNotification::TYPE_DECLINED, $notification->data['type']);
        $this->assertSame('Booking declined', $notification->data['title']);
        $this->assertSame(
            "The owner declined your request for {$listing->title} (Booking #{$booking->id}).",
            $notification->data['message'],
        );

        $alreadyDeclined = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_DECLINED,
            'start_date' => '2026-12-25',
            'end_date' => '2026-12-26',
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.decline', $alreadyDeclined))
            ->assertSessionHasErrors('booking');

        $this->assertCount(1, $renter->notifications()->get());

        $pending = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-27',
            'end_date' => '2026-12-28',
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.decline', $pending))
            ->assertForbidden();

        $this->assertCount(1, $renter->notifications()->get());
    }

    public function test_renter_cancellation_notifies_the_owner_only_after_success(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($renter)
            ->post(route('bookings.cancel', $booking))
            ->assertRedirect(route('bookings.index'));

        $notification = $owner->notifications()->sole();
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(BookingLifecycleNotification::TYPE_RENTER_CANCELLED, $notification->data['type']);
        $this->assertSame('Booking cancelled by renter', $notification->data['title']);
        $this->assertSame(
            "The renter cancelled the booking for {$listing->title} (Booking #{$booking->id}).",
            $notification->data['message'],
        );
        $this->assertSame(route('bookings.incoming', [], false), $notification->data['url']);
        $this->assertCount(0, $renter->notifications()->get());
    }

    public function test_failed_renter_cancellation_does_not_notify_the_owner(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $otherRenter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($otherRenter)
            ->post(route('bookings.cancel', $booking))
            ->assertForbidden();

        $declined = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_DECLINED,
            'start_date' => '2026-12-25',
            'end_date' => '2026-12-26',
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.cancel', $declined))
            ->assertSessionHasErrors('booking');

        $this->assertCount(0, $owner->notifications()->get());
    }

    public function test_owner_cancellation_of_overdue_unpaid_booking_notifies_the_renter(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_deadline_at' => CarbonImmutable::parse('2026-12-14 21:00:00', 'Asia/Manila'),
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.owner-cancel', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $notification = $renter->notifications()->sole();
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(BookingLifecycleNotification::TYPE_OWNER_CANCELLED, $notification->data['type']);
        $this->assertSame('Unpaid booking cancelled', $notification->data['title']);
        $this->assertSame(
            "The owner cancelled the unpaid booking for {$listing->title} (Booking #{$booking->id}) after the payment deadline.",
            $notification->data['message'],
        );
        $this->assertSame(route('bookings.index', [], false), $notification->data['url']);
        $this->assertCount(0, $owner->notifications()->get());
    }

    public function test_ineligible_owner_cancellation_does_not_notify_the_renter(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_deadline_at' => CarbonImmutable::parse('2026-12-14 23:00:00', 'Asia/Manila'),
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.owner-cancel', $booking))
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('bookings.owner-cancel', $booking))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);
        $this->assertCount(0, $renter->notifications()->get());
    }

    public function test_lazy_expiration_notifies_both_parties_once_and_ignores_expired_or_paid_bookings(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $overdue = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_deadline_at' => CarbonImmutable::parse('2026-12-14 22:00:00', 'Asia/Manila'),
        ]);
        $alreadyExpired = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_EXPIRED,
            'payment_deadline_at' => CarbonImmutable::parse('2026-12-14 20:00:00', 'Asia/Manila'),
            'start_date' => '2026-12-25',
            'end_date' => '2026-12-26',
        ]);
        $paid = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_PAID,
            'payment_deadline_at' => CarbonImmutable::parse('2026-12-14 22:00:00', 'Asia/Manila'),
            'start_date' => '2026-12-27',
            'end_date' => '2026-12-28',
        ]);

        $this->actingAs($owner)->get(route('bookings.incoming'))->assertOk();

        $this->assertSame(Booking::STATUS_EXPIRED, $overdue->fresh()->status);
        $this->assertSame(Booking::STATUS_EXPIRED, $alreadyExpired->fresh()->status);
        $this->assertSame(Booking::STATUS_ACCEPTED, $paid->fresh()->status);
        $this->assertCount(1, $owner->notifications()->get());
        $this->assertCount(1, $renter->notifications()->get());

        foreach ([$owner, $renter] as $participant) {
            $notification = $participant->notifications()->sole();
            $this->assertSame(BookingLifecycleNotification::TYPE_EXPIRED, $notification->data['type']);
            $this->assertSame('Booking expired', $notification->data['title']);
            $this->assertSame($overdue->id, $notification->data['booking_id']);
            $this->assertSame($listing->title, $notification->data['listing_title']);
            $this->assertSame(
                "The unpaid booking for {$listing->title} (Booking #{$overdue->id}) expired after the payment deadline.",
                $notification->data['message'],
            );
            $this->assertSame(
                route($participant->is($owner) ? 'bookings.incoming' : 'bookings.index', [], false),
                $notification->data['url'],
            );
        }

        $this->actingAs($renter)->get(route('bookings.index'))->assertOk();
        $this->assertCount(1, $owner->notifications()->get());
        $this->assertCount(1, $renter->notifications()->get());
        $this->assertDatabaseCount('notifications', 2);
    }
}
