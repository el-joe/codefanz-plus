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

test('the no-javascript edit page shows the note in its first group’s colour with every group selected', function () {
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Purple)->create(['position' => 0]);
    $other = NoteGroup::factory()->for($this->admin)->color(NoteColor::Red)->create(['position' => 1]);
    $unused = NoteGroup::factory()->for($this->admin)->create(['position' => 2]);
    $note = Note::factory()->inGroup($other, $group)->create(['title' => 'Blog ideas']);

    $content = $this->actingAs($this->admin)
        ->get(route('admin.notes.edit', $note))
        ->assertSuccessful()
        ->assertSee('data-note-tone="purple"', false)
        ->assertSee('value="Blog ideas"', false)
        ->assertSee('<input type="hidden" name="note_group_ids" value="">', false)
        ->assertSee('name="note_group_ids[]" multiple', false)
        ->getContent();

    expect($content)
        ->toMatch('/<option value="'.$group->id.'"[^>]*selected/')
        ->toMatch('/<option value="'.$other->id.'"[^>]*selected/')
        ->not->toMatch('/<option value="'.$unused->id.'"[^>]*selected/');
});

test('a card in several groups shows its first group and ticks every group in its no-javascript menu', function () {
    $first = NoteGroup::factory()->for($this->admin)->color(NoteColor::Orange)->create(['name' => 'Alpha', 'position' => 0]);
    $second = NoteGroup::factory()->for($this->admin)->color(NoteColor::Blue)->create(['name' => 'Beta', 'position' => 1]);
    $note = Note::factory()->inGroup($second, $first)->create();

    $content = $this->actingAs($this->admin)->get(route('admin.notes.index'))->assertSuccessful()->getContent();

    expect($content)
        ->toContain('data-note-tone="orange" data-titled="true"')
        ->toContain('action="'.route('admin.notes.groups', $note).'"')
        ->toMatch('/name="note_group_ids\[\]" value="'.$first->id.'"[^>]*checked/')
        ->toMatch('/name="note_group_ids\[\]" value="'.$second->id.'"[^>]*checked/');
});

test('a card lists every group as a tag in the owner’s order, with a +N tag naming the groups a list row hides', function () {
    $groups = NoteGroup::factory()->for($this->admin)->count(4)->sequence(
        ['name' => 'Clients', 'position' => 0, 'color' => NoteColor::Teal],
        ['name' => 'Ideas', 'position' => 1],
        ['name' => 'Team', 'position' => 2],
        ['name' => 'Personal', 'position' => 3],
    )->create();
    Note::factory()->inGroup($groups[3], $groups[1], $groups[0], $groups[2])->create(['title' => 'Many groups']);
    Note::factory()->for($this->admin)->create(['title' => 'No groups']);

    $content = $this->actingAs($this->admin)->get(route('admin.notes.index'))->assertSuccessful()->getContent();
    $xpath = htmlXPath($content);
    $card = '//article[@data-note][.//h3[normalize-space()="Many groups"]]';
    $tagNames = array_map(fn (DOMElement $tag): string => trim($tag->textContent), iterator_to_array($xpath->query($card.'//*[@data-note-tag-name]')));
    $more = $xpath->query($card.'//*[@data-note-more-tag]')->item(0);

    expect($tagNames)->toBe(['Clients', 'Ideas', 'Team', 'Personal'])
        ->and($xpath->query($card)->item(0)->getAttribute('data-note-tone'))->toBe('teal')
        ->and($more->getAttribute('title'))->toBe('Team, Personal')
        ->and($more->hasAttribute('hidden'))->toBeFalse()
        ->and(trim($xpath->query($card.'//*[@data-note-more-count]')->item(0)->textContent))->toBe('+2')
        ->and($xpath->query('//article[@data-note][.//h3[normalize-space()="No groups"]]//*[@data-note-tags]')->item(0)->hasAttribute('hidden'))->toBeTrue();
});

test('the page exposes the No group count and links Manage to the no-javascript groups page', function () {
    $group = NoteGroup::factory()->for($this->admin)->create();
    Note::factory()->inGroup($group)->create();
    Note::factory()->for($this->admin)->count(2)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index'))
        ->assertSee('data-ungrouped-count="2"', false)
        ->assertSee('href="'.route('admin.note-groups.index').'" data-open-manage', false);
});

test('group chips show counts, the No group chip and the manage controls', function () {
    $clients = NoteGroup::factory()->for($this->admin)->color(NoteColor::Teal)->create(['name' => 'Clients']);
    $ideas = NoteGroup::factory()->for($this->admin)->create(['name' => 'Ideas']);
    Note::factory()->inGroup($clients)->create();
    Note::factory()->inGroup($clients, $ideas)->create();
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
