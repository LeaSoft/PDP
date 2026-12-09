<?php

namespace Tests\Feature\Pdps;

use App\Models\Notification;
use App\Models\Pdp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Share PDP": the recipient gets an independent copy and a notification about it. */
class PdpShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipient_is_notified_about_the_shared_copy(): void
    {
        $owner = User::factory()->create(['name' => 'Helen']);
        $sofia = User::factory()->create(['name' => 'Sofia Novak']);
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'Middle QA', 'priority' => 'High', 'status' => 'In Progress']);

        $res = $this->actingAs($owner)->postJson("/pdps/{$pdp->id}/transfer.json", ['user_id' => $sofia->id])->assertCreated();
        $copyId = $res->json('id');

        $this->assertSame($sofia->id, Pdp::find($copyId)->user_id);
        $note = Notification::query()->where('user_id', $sofia->id)->sole();
        $this->assertSame('A PDP was shared with you', $note->title);
        $this->assertStringContainsString('Helen shared a copy of the PDP “Middle QA”', $note->message);
        $this->assertSame("/pdps/{$copyId}", $note->url);
        // The sharer gets nothing
        $this->assertFalse(Notification::query()->where('user_id', $owner->id)->exists());
    }

    public function test_nobody_is_notified_when_sharing_is_refused(): void
    {
        $owner = User::factory()->create();
        $pdp = Pdp::create(['user_id' => $owner->id, 'title' => 'P', 'priority' => 'Low', 'status' => 'Planned']);

        $this->actingAs($owner)->postJson("/pdps/{$pdp->id}/transfer.json", ['user_id' => $owner->id])->assertUnprocessable();

        $this->assertSame(0, Notification::query()->count());
    }
}
