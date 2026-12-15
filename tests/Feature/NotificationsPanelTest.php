<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bell panel: the latest notifications, read and unread, and "Mark all as read". */
class NotificationsPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_lists_read_and_unread_and_marks_them(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $read = Notification::create(['user_id' => $me->id, 'title' => 'Old', 'message' => 'Iryna created a PDP', 'read' => true]);
        $unread = Notification::create(['user_id' => $me->id, 'title' => 'New', 'message' => 'Oleh approved your entry']);
        $theirs = Notification::create(['user_id' => $other->id, 'title' => 'Theirs']);

        $this->actingAs($me)->getJson('/notifications.json')->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $unread->id)
            ->assertJsonPath('0.read', false)
            ->assertJsonPath('1.read', true);
        $this->actingAs($me)->getJson('/notifications.unread.json')->assertJsonCount(1);
        $this->actingAs($me)->getJson('/notifications.unread-count.json')->assertJsonPath('count', 1);

        // One opened: read, with the time
        $this->actingAs($me)->postJson("/notifications/{$unread->id}/read")->assertOk();
        $this->assertTrue($unread->fresh()->read);
        $this->assertNotNull($unread->fresh()->read_at);

        // Someone else's stays as it is
        $this->actingAs($me)->postJson("/notifications/{$theirs->id}/read")->assertOk();
        $this->assertFalse($theirs->fresh()->read);

        // "Mark all as read" covers what the panel showed; a newer one stays unread
        $shown = Notification::create(['user_id' => $me->id, 'title' => 'Shown']);
        $newer = Notification::create(['user_id' => $me->id, 'title' => 'Arrived meanwhile']);
        $this->actingAs($me)->postJson('/notifications/read-all', ['up_to' => $shown->id])->assertOk();
        $this->assertTrue($shown->fresh()->read);
        $this->assertFalse($newer->fresh()->read);

        Notification::create(['user_id' => $me->id, 'title' => 'Another']);
        $this->actingAs($me)->postJson('/notifications/read-all')->assertOk();
        $this->actingAs($me)->getJson('/notifications.unread.json')->assertJsonCount(0);
        $this->actingAs($me)->getJson('/notifications.unread-count.json')->assertJsonPath('count', 0);
        $this->assertTrue($read->fresh()->read);
    }
}
