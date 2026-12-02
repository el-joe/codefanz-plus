<?php

use App\Enums\NoteColor;
use App\Enums\Role;
use App\Models\Note;
use App\Models\NoteGroup;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->role(Role::Developer)->create();
});

test('a first visit shows the empty state with the composer and no filters', function () {
    $response = $this->actingAs($this->admin)
        ->get(route('admin.notes.index'))
        ->assertSuccessful()
        ->assertSee('Your notes live here')
        ->assertSee('Create your first note')
        ->assertSee('images/admin/notes/empty-state.avif', false)
        ->assertSee('images/admin/notes/empty-state.webp', false)
        ->assertSee('data-note-composer', false)
        ->assertSee('0 notes')
        ->assertDontSee('No notes match');

    expect($response->getContent())->toMatch('/data-notes-filters\s+hidden/');
});

test('a search without matches shows the no-results state with a way back', function () {
    Note::factory()->for($this->admin)->create(['title' => 'Groceries']);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['q' => 'invoice 2025']))
        ->assertSuccessful()
        ->assertSee('No notes match “invoice 2025”', false)
        ->assertSee('Clear search')
        ->assertSee('1 note')
        ->assertDontSee('Your notes live here');
});

test('cards carry their group colour, pin state and escaped text with line breaks kept', function () {
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Teal)->create(['name' => 'Clients']);
    Note::factory()->inGroup($group)->pinned()->create(['title' => 'Follow-ups', 'content' => "Line one\nLine two"]);
    Note::factory()->for($this->admin)->create(['title' => '<script>alert(1)</script>', 'content' => 'Plain']);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index'))
        ->assertSuccessful()
        ->assertSee('data-note-tone="teal" data-titled="true" data-pinned="true"', false)
        ->assertSee('data-note-tone="default" data-titled="true" data-pinned="false"', false)
        ->assertSee("Line one\nLine two", false)
        ->assertSee('whitespace-pre-line', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertSee('Clients')
        ->assertSee('2 notes');
});

test('group filter chips mark the active group', function () {
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Yellow)->create(['name' => 'Ideas']);
    Note::factory()->inGroup($group)->create();

    $response = $this->actingAs($this->admin)->get(route('admin.notes.index', ['group' => $group->id]))->assertSuccessful();

    expect($response->getContent())
        ->toMatch('/href="[^"]*group='.$group->id.'[^"]*" data-chip-link\s+aria-current="true"/')
        ->toContain('name="group" value="'.$group->id.'"');
});

test('the notes page renders right-to-left in arabic', function () {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create(['locale' => 'ar']);
    Note::factory()->for($admin)->create(['title' => 'مزامنة خارطة الطريق']);

    $this->actingAs($admin)
        ->get(route('admin.notes.index'))
        ->assertSuccessful()
        ->assertSee('dir="rtl"', false)
        ->assertSee('ملاحظاتي')
        ->assertSee('خاصة — لا يرى ملاحظاتك أحد سواك.')
        ->assertSee('اكتب ملاحظة…')
        ->assertSee('ملاحظة واحدة')
        ->assertSee('مزامنة خارطة الطريق');
});

test('the no-javascript edit page shows the note in its group colour', function () {
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Purple)->create();
    $note = Note::factory()->inGroup($group)->create(['title' => 'Blog ideas']);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.edit', $note))
        ->assertSuccessful()
        ->assertSee('data-note-tone="purple"', false)
        ->assertSee('value="Blog ideas"', false)
        ->assertSee('name="note_group_id"', false);
});

test('group chips show counts, the No group chip and the manage controls', function () {
    $clients = NoteGroup::factory()->for($this->admin)->color(NoteColor::Teal)->create(['name' => 'Clients']);
    Note::factory()->inGroup($clients)->count(2)->create();
    Note::factory()->for($this->admin)->create();

    $content = $this->actingAs($this->admin)->get(route('admin.notes.index'))->assertSuccessful()->getContent();

    expect($content)
        ->toMatch('/data-group-id="'.$clients->id.'".*?Clients<\/span>\s*<span data-chip-count[^>]*>2<\/span>/s')
        ->toMatch('/No group<\/span>\s*<span data-chip-count[^>]*>1<\/span>/')
        ->toContain('data-group-picker')
        ->toContain('data-manage-groups')
        ->toContain('data-open-manage')
        ->toContain('data-groups="')
        ->not->toContain('Create your first group</span>');
});

test('without groups the chip row invites creating the first one', function () {
    Note::factory()->for($this->admin)->create();

    $content = $this->actingAs($this->admin)->get(route('admin.notes.index'))->assertSuccessful()->getContent();

    expect($content)
        ->toContain('Create your first group')
        ->toMatch('/data-ungrouped-chip class="contents"\s+hidden/')
        ->not->toMatch('/data-no-groups-hint[^>]*\shidden/');
});

test('the grid layout is the default', function () {
    Note::factory()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index'))
        ->assertSee('data-notes-view="grid"', false)
        ->assertSee('data-view-option="grid" aria-pressed="true"', false);
});

test('the list layout renders from the notes_view cookie', function () {
    Note::factory()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->withUnencryptedCookie('notes_view', 'list')
        ->get(route('admin.notes.index'))
        ->assertSee('data-notes-view="list"', false)
        ->assertSee('data-view-option="list" aria-pressed="true"', false);
});

test('the view query overrides the cookie and invalid values fall back to grid', function () {
    Note::factory()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->withUnencryptedCookie('notes_view', 'grid')
        ->get(route('admin.notes.index', ['view' => 'list']))
        ->assertSee('data-notes-view="list"', false);

    $this->actingAs($this->admin)
        ->withUnencryptedCookie('notes_view', 'mosaic')
        ->get(route('admin.notes.index', ['view' => '<script>']))
        ->assertSee('data-notes-view="grid"', false);
});
