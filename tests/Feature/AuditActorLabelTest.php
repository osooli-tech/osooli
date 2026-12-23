<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\AuditLogs\AuditLogIndex;
use App\Models\AuditLog;
use App\Models\Owner;
use App\Support\AuditActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** An entry with no staff member names who acted, and never claims a deletion it cannot know. */
class AuditActorLabelTest extends TestCase
{
    use RefreshDatabase;

    private function label(string $action, ?int $ownerId): string
    {
        return AuditActions::actorLabel(AuditLog::create(['action' => $action, 'owner_id' => $ownerId]));
    }

    public function test_the_label_follows_what_the_entry_can_prove(): void
    {
        $owner = Owner::create(['name' => 'مالك'])->id;

        $this->assertSame(__('audit_logs.actor.system'), $this->label('portal_grant_pending', $owner));
        $this->assertSame(__('audit_logs.actor.owner'), $this->label('portal_signed_in', $owner));
        $this->assertSame(__('audit_logs.actor.owner'), $this->label('download', $owner));
        $this->assertSame(__('audit_logs.actor.unknown'), $this->label('portal_grant_added', $owner));
        $this->assertSame(__('audit_logs.actor.unknown'), $this->label('parcel.update', null));
    }

    public function test_the_screen_shows_words_not_codes(): void
    {
        $this->label('portal_grant_pending', Owner::create(['name' => 'مالك'])->id);

        Livewire::test(AuditLogIndex::class)
            ->assertSee(__('audit_logs.actor.system'))
            ->assertSee(__('audit_logs.actions.portal_grant_pending'));
    }
}
