<?php

use App\Enums\NoteColor;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Note;
use App\Models\NoteGroup;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->role(Role::Developer)->create();
});

test('guests are redirected to the login page', function () {
    $this->get(route('admin.notes.index'))->assertRedirect(route('login'));
    $this->post(route('admin.notes.store'), ['title' => 'Hello'])->assertRedirect(route('login'));

    expect(Note::query()->count())->toBe(0);
});

test('users without admin access cannot open notes', function () {
    $client = User::factory()->client()->create();

    $this->actingAs($client)->get(route('admin.notes.index'))->assertForbidden();
});

test('an admin sees only their own notes', function () {
    Note::factory()->for($this->admin)->create(['title' => 'My shopping list']);
    Note::factory()->create(['title' => 'Someone else’s secret']);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index'))
        ->assertSuccessful()
        ->assertSee('My shopping list')
        ->assertDontSee('Someone else’s secret');
});

test('the sidebar links to notes', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertSuccessful()
        ->assertSee(route('admin.notes.index'), false);
});

test('an admin creates a note in several groups from the form', function () {
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Yellow)->create(['position' => 0]);
    $other = NoteGroup::factory()->for($this->admin)->color(NoteColor::Blue)->create(['position' => 1]);

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->post(route('admin.notes.store'), ['title' => '  Call the client  ', 'content' => '', 'note_group_ids' => [(string) $other->id, (string) $group->id], 'is_pinned' => '1'])
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Note saved.');

    $note = Note::query()->sole();

    expect($note->user_id)->toBe($this->admin->id)
        ->and($note->title)->toBe('Call the client')
        ->and($note->content)->toBeNull()
        ->and($note->groups->modelKeys())->toBe([$group->id, $other->id])
        ->and($note->effectiveColor())->toBe(NoteColor::Yellow)
        ->and($note->is_pinned)->toBeTrue()
        ->and($note->pinned_at)->not->toBeNull()
        ->and(AuditLog::query()->count())->toBe(0);
});

test('an admin creates a note over JSON and gets the note back', function () {
    $response = $this->actingAs($this->admin)
        ->postJson(route('admin.notes.store'), ['content' => 'Remember the deploy window'])
        ->assertCreated()
        ->assertJsonPath('message', 'Note saved.')
        ->assertJsonPath('note.title', null)
        ->assertJsonPath('note.content', 'Remember the deploy window')
        ->assertJsonPath('note.color', 'default')
        ->assertJsonPath('note.color_label', 'Default')
        ->assertJsonPath('note.groups', [])
        ->assertJsonPath('note.is_pinned', false);

    $note = Note::query()->sole();

    $response->assertJsonPath('note.id', $note->id)
        ->assertJsonPath('note.urls.update', route('admin.notes.update', $note))
        ->assertJsonPath('note.urls.pin', route('admin.notes.pin', $note))
        ->assertJsonPath('note.urls.groups', route('admin.notes.groups', $note))
        ->assertJsonPath('note.urls.attach_group', route('admin.notes.groups.attach', [$note, '__GROUP__']))
        ->assertJsonPath('note.urls.detach_group', route('admin.notes.groups.detach', [$note, '__GROUP__']))
        ->assertJsonStructure(['note' => ['updated_at', 'updated_human', 'urls' => ['edit', 'update', 'destroy', 'pin', 'groups', 'attach_group', 'detach_group', 'restore']]]);
});

test('an admin creates a note in several groups over JSON', function () {
    $ideas = NoteGroup::factory()->for($this->admin)->color(NoteColor::Green)->create(['name' => 'Ideas', 'position' => 1]);
    $work = NoteGroup::factory()->for($this->admin)->color(NoteColor::Red)->create(['name' => 'Work', 'position' => 0]);

    $this->actingAs($this->admin)
        ->postJson(route('admin.notes.store'), ['title' => 'Plan', 'note_group_ids' => [$ideas->id, $work->id]])
        ->assertCreated()
        ->assertJsonPath('note.color', 'red')
        ->assertJsonPath('note.groups', [
            ['id' => $work->id, 'name' => 'Work', 'color' => 'red'],
            ['id' => $ideas->id, 'name' => 'Ideas', 'color' => 'green'],
        ]);
});

test('note input is validated', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->postJson(route('admin.notes.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Note::query()->count())->toBe(0);
})->with([
    'title and content both empty' => [['title' => ' ', 'content' => ''], 'title'],
    'title too long' => [['title' => str_repeat('a', 161)], 'title'],
    'content too long' => [['content' => str_repeat('a', 20001)], 'content'],
    'unknown group' => [['title' => 'Hi', 'note_group_ids' => [999999]], 'note_group_ids.0'],
    'group id not an integer' => [['title' => 'Hi', 'note_group_ids' => ['work']], 'note_group_ids.0'],
    'groups not a list' => [['title' => 'Hi', 'note_group_ids' => 'work'], 'note_group_ids'],
    'more than 30 groups' => [['title' => 'Hi', 'note_group_ids' => range(1, 31)], 'note_group_ids'],
    'pinned not a boolean' => [['title' => 'Hi', 'is_pinned' => 'maybe'], 'is_pinned'],
]);

test('the same group may not be sent twice', function () {
    $group = NoteGroup::factory()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->postJson(route('admin.notes.store'), ['title' => 'Hi', 'note_group_ids' => [$group->id, $group->id]])
        ->assertJsonValidationErrors(['note_group_ids.0', 'note_group_ids.1']);

    expect(Note::query()->count())->toBe(0);
});

test('an admin updates their note', function () {
    $note = Note::factory()->for($this->admin)->create();
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Blue)->create();

    $this->actingAs($this->admin)
        ->put(route('admin.notes.update', $note), ['title' => 'Renamed', 'content' => 'New body', 'note_group_ids' => [$group->id], 'is_pinned' => '0'])
        ->assertRedirect(route('admin.notes.index'));

    expect($note->fresh())
        ->title->toBe('Renamed')
        ->content->toBe('New body')
        ->groups->modelKeys()->toBe([$group->id]);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.notes.update', $note), ['title' => 'Inline edit', 'content' => null])
        ->assertSuccessful()
        ->assertJsonPath('note.title', 'Inline edit')
        ->assertJsonPath('note.content', null)
        ->assertJsonPath('note.color', 'blue')
        ->assertJsonPath('note.groups.0.id', $group->id);
});

test('updating a note clears its groups only when note_group_ids is sent', function () {
    $group = NoteGroup::factory()->for($this->admin)->create();
    $note = Note::factory()->inGroup($group)->create();

    $this->actingAs($this->admin)
        ->putJson(route('admin.notes.update', $note), ['title' => 'Kept', 'content' => null, 'note_group_ids' => []])
        ->assertSuccessful()
        ->assertJsonPath('note.groups', []);

    $note->groups()->attach($group);

    // The no-JavaScript form sends a hidden empty note_group_ids before its unticked checkboxes.
    $this->actingAs($this->admin)
        ->put(route('admin.notes.update', $note), ['title' => 'Kept', 'content' => '', 'note_group_ids' => ''])
        ->assertRedirect(route('admin.notes.index'));

    expect($note->groups()->count())->toBe(0);
});

test('the edit page renders for the owner', function () {
    $note = Note::factory()->for($this->admin)->create(['content' => 'Draft body']);

    $this->actingAs($this->admin)->get(route('admin.notes.edit', $note))->assertSuccessful()->assertSee('Draft body');
});

test('another admin’s note answers 404 on every route', function (string $user) {
    $actor = $user === 'super admin' ? User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create() : $this->admin;
    $foreignGroup = NoteGroup::factory()->create();
    $note = Note::factory()->inGroup($foreignGroup)->create(['title' => 'Private']);
    $trashed = Note::factory()->create();
    $trashed->delete();

    $this->actingAs($actor)->get(route('admin.notes.edit', $note))->assertNotFound();
    $this->actingAs($actor)->putJson(route('admin.notes.update', $note), ['title' => 'Hijacked'])->assertNotFound();
    $this->actingAs($actor)->patchJson(route('admin.notes.pin', $note))->assertNotFound();
    $this->actingAs($actor)->putJson(route('admin.notes.groups', $note), ['note_group_ids' => []])->assertNotFound();
    $this->actingAs($actor)->postJson(route('admin.notes.groups.attach', [$note, $foreignGroup]))->assertNotFound();
    $this->actingAs($actor)->deleteJson(route('admin.notes.groups.detach', [$note, $foreignGroup]))->assertNotFound();
    $this->actingAs($actor)->deleteJson(route('admin.notes.destroy', $note))->assertNotFound();
    $this->actingAs($actor)->postJson(route('admin.notes.restore', $trashed))->assertNotFound();

    expect($note->fresh())
        ->title->toBe('Private')
        ->is_pinned->toBeFalse()
        ->trashed()->toBeFalse()
        ->groups->modelKeys()->toBe([$foreignGroup->id])
        ->and($trashed->fresh()->trashed())->toBeTrue();
})->with(['admin', 'super admin']);

test('pinning moves a note to the top and unpinning returns it to recency order', function () {
    $this->travelTo(now()->subHour());
    $old = Note::factory()->for($this->admin)->create(['title' => 'Old note']);
    $this->travelBack();
    $new = Note::factory()->for($this->admin)->create(['title' => 'New note']);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.notes.pin', $old))
        ->assertSuccessful()
        ->assertJsonPath('message', 'Note pinned.')
        ->assertJsonPath('note.is_pinned', true);

    expect($this->admin->notes()->ordered()->pluck('id')->all())->toBe([$old->id, $new->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index'))
        ->assertViewHas('pinned', fn ($pinned) => $pinned->pluck('id')->all() === [$old->id])
        ->assertViewHas('notes', fn ($notes) => $notes->pluck('id')->all() === [$new->id]);

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->patch(route('admin.notes.pin', $old))
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Note unpinned.');

    expect($old->fresh())->is_pinned->toBeFalse()->pinned_at->toBeNull();
});

test('an admin replaces a note’s groups and clears them', function () {
    $ideas = NoteGroup::factory()->for($this->admin)->color(NoteColor::Green)->create(['name' => 'Ideas', 'position' => 0]);
    $work = NoteGroup::factory()->for($this->admin)->color(NoteColor::Red)->create(['name' => 'Work', 'position' => 1]);
    $home = NoteGroup::factory()->for($this->admin)->create(['name' => 'Home', 'position' => 2]);
    $note = Note::factory()->inGroup($home)->create();

    $this->actingAs($this->admin)
        ->putJson(route('admin.notes.groups', $note), ['note_group_ids' => [$work->id, $ideas->id]])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Note groups updated.')
        ->assertJsonPath('note.color', 'green')
        ->assertJsonPath('note.color_label', 'Green')
        ->assertJsonPath('note.groups', [
            ['id' => $ideas->id, 'name' => 'Ideas', 'color' => 'green'],
            ['id' => $work->id, 'name' => 'Work', 'color' => 'red'],
        ]);

    expect($note->groups()->pluck('note_groups.id')->all())->toBe([$ideas->id, $work->id]);

    $this->actingAs($this->admin)
        ->putJson(route('admin.notes.groups', $note), ['note_group_ids' => []])
        ->assertSuccessful()
        ->assertJsonPath('note.groups', [])
        ->assertJsonPath('note.color', 'default');

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->put(route('admin.notes.groups', $note), ['note_group_ids' => [(string) $home->id]])
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Note groups updated.');

    expect($note->groups()->pluck('note_groups.id')->all())->toBe([$home->id]);

    $this->actingAs($this->admin)
        ->put(route('admin.notes.groups', $note), ['note_group_ids' => ''])
        ->assertSessionHas('toast', 'Note groups updated.');

    expect($note->groups()->count())->toBe(0);

    $this->actingAs($this->admin)
        ->putJson(route('admin.notes.groups', $note), [])
        ->assertJsonValidationErrors('note_group_ids');
});

test('an admin adds a note to one group and removes it again', function () {
    $ideas = NoteGroup::factory()->for($this->admin)->color(NoteColor::Green)->create(['name' => 'Ideas', 'position' => 1]);
    $work = NoteGroup::factory()->for($this->admin)->color(NoteColor::Red)->create(['name' => 'Work', 'position' => 0]);
    $note = Note::factory()->inGroup($ideas)->create();

    $this->actingAs($this->admin)
        ->postJson(route('admin.notes.groups.attach', [$note, $work]))
        ->assertSuccessful()
        ->assertJsonPath('message', 'Added to Work.')
        ->assertJsonPath('note.color', 'red')
        ->assertJsonPath('note.groups.*.id', [$work->id, $ideas->id]);

    $this->actingAs($this->admin)
        ->postJson(route('admin.notes.groups.attach', [$note, $work]))
        ->assertSuccessful()
        ->assertJsonPath('note.groups.*.id', [$work->id, $ideas->id]);

    expect($note->groups()->count())->toBe(2);

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->delete(route('admin.notes.groups.detach', [$note, $work]))
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Removed from Work.');

    expect($note->groups()->pluck('note_groups.id')->all())->toBe([$ideas->id]);

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.notes.groups.detach', [$note, $work]))
        ->assertSuccessful()
        ->assertJsonPath('message', 'Removed from Work.')
        ->assertJsonPath('note.groups.*.id', [$ideas->id]);
});

test('deleting a note soft deletes it with an undo link that restores it', function () {
    $note = Note::factory()->for($this->admin)->create(['title' => 'Oops']);

    $this->actingAs($this->admin)
        ->from(route('admin.notes.edit', $note))
        ->delete(route('admin.notes.destroy', $note))
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Note deleted.')
        ->assertSessionHas('undo_url', route('admin.notes.restore', $note));

    expect($note->fresh()->trashed())->toBeTrue();
    $this->actingAs($this->admin)->get(route('admin.notes.index'))->assertDontSee('Oops');

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->post(route('admin.notes.restore', $note))
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Note restored.');

    expect($note->fresh()->trashed())->toBeFalse();
});

test('deleting and restoring over JSON', function () {
    $note = Note::factory()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.notes.destroy', $note))
        ->assertSuccessful()
        ->assertJsonPath('note.deleted', true)
        ->assertJsonPath('undo_url', route('admin.notes.restore', $note));

    $this->actingAs($this->admin)
        ->postJson(route('admin.notes.restore', $note))
        ->assertSuccessful()
        ->assertJsonPath('note.deleted', false);

    $this->actingAs($this->admin)->postJson(route('admin.notes.restore', $note))->assertNotFound();
});

test('notes can be searched', function () {
    Note::factory()->for($this->admin)->create(['title' => 'Invoice reminder', 'content' => 'Send it']);
    Note::factory()->for($this->admin)->create(['title' => 'Groceries', 'content' => 'Milk and invoice paper']);
    Note::factory()->for($this->admin)->create(['title' => 'Brainstorm', 'content' => '100% done']);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['q' => 'invoice']))
        ->assertSee('Invoice reminder')
        ->assertSee('Groceries')
        ->assertDontSee('Brainstorm');

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['q' => '%']))
        ->assertSee('Brainstorm')
        ->assertDontSee('Invoice reminder');
});

test('force deleting a user deletes their notes', function () {
    $owner = User::factory()->role(Role::Developer)->create();
    Note::factory()->for($owner)->count(2)->create();
    $kept = Note::factory()->for($this->admin)->create();

    $owner->forceDelete();

    expect(Note::withTrashed()->pluck('id')->all())->toBe([$kept->id]);
});
