<?php

use App\Enums\NoteColor;
use App\Enums\Role;
use App\Models\Note;
use App\Models\NoteGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = User::factory()->role(Role::Developer)->create();
});

test('guests and users without admin access cannot manage groups', function () {
    $this->getJson(route('admin.note-groups.index'))->assertUnauthorized();
    $this->post(route('admin.note-groups.store'), ['name' => 'Work'])->assertRedirect(route('login'));

    $client = User::factory()->client()->create();
    $this->actingAs($client)->getJson(route('admin.note-groups.index'))->assertForbidden();
    $this->actingAs($client)->postJson(route('admin.note-groups.store'), ['name' => 'Work'])->assertForbidden();

    expect(NoteGroup::query()->count())->toBe(0);
});

test('an admin creates a group from the form', function () {
    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->post(route('admin.note-groups.store'), ['name' => '  Work  ', 'color' => 'teal'])
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Group created.');

    expect(NoteGroup::query()->sole())
        ->user_id->toBe($this->admin->id)
        ->name->toBe('Work')
        ->color->toBe(NoteColor::Teal);
});

test('an admin creates groups over JSON and new groups go last', function () {
    NoteGroup::factory()->for($this->admin)->create(['position' => 4]);

    $response = $this->actingAs($this->admin)
        ->postJson(route('admin.note-groups.store'), ['name' => 'Personal'])
        ->assertCreated()
        ->assertJsonPath('message', 'Group created.')
        ->assertJsonPath('group.name', 'Personal')
        ->assertJsonPath('group.color', 'default')
        ->assertJsonPath('group.color_label', 'Default')
        ->assertJsonPath('group.position', 5)
        ->assertJsonPath('group.notes_count', 0);

    $group = NoteGroup::query()->where('name', 'Personal')->sole();

    $response->assertJsonPath('group.id', $group->id)
        ->assertJsonPath('group.urls.update', route('admin.note-groups.update', $group))
        ->assertJsonPath('group.urls.destroy', route('admin.note-groups.destroy', $group));
});

test('group input is validated', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->postJson(route('admin.note-groups.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(NoteGroup::query()->count())->toBe(0);
})->with([
    'name empty' => [['name' => '   '], 'name'],
    'name too long' => [['name' => str_repeat('a', 61)], 'name'],
    'unknown color' => [['name' => 'Work', 'color' => 'gold'], 'color'],
]);

test('group names are unique per user, ignoring case, but may repeat across users', function () {
    NoteGroup::factory()->for($this->admin)->create(['name' => 'Work']);
    NoteGroup::factory()->create(['name' => 'Ideas']);

    $this->actingAs($this->admin)
        ->postJson(route('admin.note-groups.store'), ['name' => 'work'])
        ->assertJsonValidationErrors(['name' => 'You already have a group with this name.']);

    $this->actingAs($this->admin)
        ->postJson(route('admin.note-groups.store'), ['name' => 'Ideas'])
        ->assertCreated();

    expect($this->admin->noteGroups()->pluck('name')->sort()->values()->all())->toBe(['Ideas', 'Work']);
});

test('an admin keeps at most 30 groups', function () {
    NoteGroup::factory()->for($this->admin)->count(30)->create();

    $this->actingAs($this->admin)
        ->postJson(route('admin.note-groups.store'), ['name' => 'One too many'])
        ->assertJsonValidationErrors(['name' => 'You can keep up to 30 groups. Delete one to add another.']);

    expect($this->admin->noteGroups()->count())->toBe(30);
});

test('an admin renames and recolours a group', function () {
    $group = NoteGroup::factory()->for($this->admin)->create(['name' => 'Work']);
    NoteGroup::factory()->for($this->admin)->create(['name' => 'Home']);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.update', $group), ['name' => 'WORK', 'color' => 'red'])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Group saved.')
        ->assertJsonPath('group.name', 'WORK')
        ->assertJsonPath('group.color', 'red');

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.update', $group), ['name' => 'home'])
        ->assertJsonValidationErrors('name');

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->put(route('admin.note-groups.update', $group), ['name' => 'Office'])
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Group saved.');

    expect($group->fresh())->name->toBe('Office')->color->toBe(NoteColor::Red);
});

test('another admin’s group answers 404 and cannot be assigned to a note', function (string $user) {
    $actor = $user === 'super admin' ? User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create() : $this->admin;
    $foreign = NoteGroup::factory()->create(['name' => 'Private']);
    $note = Note::factory()->for($actor)->create();

    $this->actingAs($actor)->patchJson(route('admin.note-groups.update', $foreign), ['name' => 'Hijacked'])->assertNotFound();
    $this->actingAs($actor)->deleteJson(route('admin.note-groups.destroy', $foreign))->assertNotFound();
    $this->actingAs($actor)->patchJson(route('admin.note-groups.reorder'), ['ids' => [$foreign->id]])->assertJsonValidationErrors('ids.0');
    $this->actingAs($actor)->putJson(route('admin.notes.groups', $note), ['note_group_ids' => [$foreign->id]])->assertJsonValidationErrors('note_group_ids.0');
    $this->actingAs($actor)->putJson(route('admin.notes.update', $note), ['title' => 'Hi', 'note_group_ids' => [$foreign->id]])->assertJsonValidationErrors('note_group_ids.0');
    $this->actingAs($actor)->postJson(route('admin.notes.store'), ['title' => 'Hi', 'note_group_ids' => [$foreign->id]])->assertJsonValidationErrors('note_group_ids.0');
    $this->actingAs($actor)->postJson(route('admin.notes.groups.attach', [$note, $foreign]))->assertNotFound();
    $this->actingAs($actor)->deleteJson(route('admin.notes.groups.detach', [$note, $foreign]))->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Private')
        ->and($note->groups()->count())->toBe(0)
        ->and(Note::query()->count())->toBe(1);
})->with(['admin', 'super admin']);

test('deleting a group removes it from its notes instead of deleting them', function () {
    $group = NoteGroup::factory()->for($this->admin)->create();
    $kept = NoteGroup::factory()->for($this->admin)->color(NoteColor::Teal)->create();
    $notes = Note::factory()->inGroup($group)->count(2)->create();
    $both = Note::factory()->inGroup($group, $kept)->create();
    $trashed = Note::factory()->inGroup($group)->create();
    $trashed->delete();
    $untouched = Note::factory()->inGroup($kept)->create();

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.note-groups.destroy', $group))
        ->assertSuccessful()
        ->assertJsonPath('message', 'Group deleted.')
        ->assertJsonPath('id', $group->id)
        ->assertJsonPath('affected_note_ids', [...$notes->modelKeys(), $both->id, $trashed->id]);

    expect(NoteGroup::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(Note::withTrashed()->count())->toBe(5)
        ->and(Note::query()->whereKey($notes->modelKeys())->doesntHave('groups')->count())->toBe(2)
        ->and($both->groups()->pluck('note_groups.id')->all())->toBe([$kept->id])
        ->and($both->fresh()->effectiveColor())->toBe(NoteColor::Teal)
        ->and($untouched->groups()->pluck('note_groups.id')->all())->toBe([$kept->id]);

    $other = NoteGroup::factory()->for($this->admin)->create();

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->delete(route('admin.note-groups.destroy', $other))
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Group deleted.');

    expect(NoteGroup::query()->pluck('id')->all())->toBe([$kept->id]);
});

test('groups are listed by position then name with live note counts', function () {
    $later = NoteGroup::factory()->for($this->admin)->create(['name' => 'Alpha', 'position' => 2]);
    $beta = NoteGroup::factory()->for($this->admin)->create(['name' => 'Beta', 'position' => 1]);
    $aardvark = NoteGroup::factory()->for($this->admin)->create(['name' => 'Aardvark', 'position' => 1]);
    NoteGroup::factory()->create(['name' => 'Not mine']);
    Note::factory()->inGroup($beta)->count(2)->create();
    Note::factory()->inGroup($beta, $later)->create();
    Note::factory()->inGroup($beta)->create()->delete();

    $this->actingAs($this->admin)
        ->getJson(route('admin.note-groups.index'))
        ->assertSuccessful()
        ->assertJsonCount(3, 'groups')
        ->assertJsonPath('groups.*.id', [$aardvark->id, $beta->id, $later->id])
        ->assertJsonPath('groups.*.notes_count', [0, 3, 1]);
});

test('without javascript the groups page lists the admin’s own groups with forms to edit, move, delete and add', function () {
    [$first, $second, $third] = NoteGroup::factory()->for($this->admin)->count(3)->sequence(
        ['name' => 'Clients', 'position' => 0],
        ['name' => 'Ideas', 'position' => 1],
        ['name' => 'Team', 'position' => 2],
    )->create();
    NoteGroup::factory()->create(['name' => 'Someone else’s']);
    Note::factory()->inGroup($first, $second)->count(2)->create();

    $content = $this->actingAs($this->admin)
        ->get(route('admin.note-groups.index'))
        ->assertSuccessful()
        ->assertSee('Manage groups')
        ->assertSee('value="Clients"', false)
        ->assertSee('Delete “Clients”?', false)
        ->assertSee('It will be removed from 2 notes. The notes stay.')
        ->assertSee('action="'.route('admin.note-groups.update', $first).'"', false)
        ->assertSee('action="'.route('admin.note-groups.destroy', $first).'"', false)
        ->assertSee('action="'.route('admin.note-groups.store').'"', false)
        ->assertSee('3 of 30 groups')
        ->assertDontSee('Someone else’s')
        ->getContent();

    $rows = htmlXPath($content)->query('//li[@data-group-row]');
    $orderSent = fn (int $row, int $form): array => array_map(
        fn (DOMElement $input): string => $input->getAttribute('value'),
        iterator_to_array(htmlXPath($content)->query('(//li[@data-group-row])['.$row.']//form['.$form.']//input[@name="ids[]"]')),
    );

    expect($rows->length)->toBe(3)
        ->and($orderSent(2, 1))->toBe([(string) $second->id, (string) $first->id, (string) $third->id])
        ->and($orderSent(2, 2))->toBe([(string) $first->id, (string) $third->id, (string) $second->id])
        ->and($orderSent(1, 1))->toBe([]);
});

test('the groups page shows the arabic delete warning with the right plural', function (int $notes, string $warning) {
    $admin = User::factory()->role(Role::SuperAdmin)->withConfirmedTwoFactor()->create(['locale' => 'ar']);
    $group = NoteGroup::factory()->for($admin)->create(['name' => 'العملاء']);
    Note::factory()->inGroup($group)->count($notes)->create();

    $this->actingAs($admin)
        ->get(route('admin.note-groups.index'))
        ->assertSuccessful()
        ->assertSee('dir="rtl"', false)
        ->assertSee('حذف «العملاء»؟', false)
        ->assertSee($warning);
})->with([
    'one' => [1, 'ستُزال من ملاحظة واحدة، وتبقى الملاحظة كما هي.'],
    'two' => [2, 'ستُزال من ملاحظتين، وتبقى الملاحظات كما هي.'],
    'few' => [3, 'ستُزال من 3 ملاحظات، وتبقى الملاحظات كما هي.'],
    'many' => [11, 'ستُزال من 11 ملاحظة، وتبقى الملاحظات كما هي.'],
]);

test('the groups page form actions return to it with a toast', function () {
    $group = NoteGroup::factory()->for($this->admin)->create(['name' => 'Clients']);

    $this->actingAs($this->admin)
        ->from(route('admin.note-groups.index'))
        ->patch(route('admin.note-groups.update', $group), ['name' => 'Customers', 'color' => 'blue'])
        ->assertRedirect(route('admin.note-groups.index'))
        ->assertSessionHas('toast', 'Group saved.');

    expect($group->refresh())->name->toBe('Customers')->color->toBe(NoteColor::Blue);
});

test('an admin reorders their groups', function () {
    [$first, $second, $third] = NoteGroup::factory()->for($this->admin)->count(3)->sequence(
        ['name' => 'A', 'position' => 0],
        ['name' => 'B', 'position' => 1],
        ['name' => 'C', 'position' => 2],
    )->create();

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.reorder'), ['ids' => [$third->id, $first->id, $second->id]])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Groups reordered.')
        ->assertJsonPath('groups.*.id', [$third->id, $first->id, $second->id]);

    expect($this->admin->noteGroups()->ordered()->pluck('id')->all())->toBe([$third->id, $first->id, $second->id]);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.reorder'), ['ids' => [$first->id, $first->id]])
        ->assertJsonValidationErrors('ids.0');

    $this->actingAs($this->admin)
        ->from(route('admin.notes.index'))
        ->patch(route('admin.note-groups.reorder'), ['ids' => [$first->id, $second->id, $third->id]])
        ->assertRedirect(route('admin.notes.index'))
        ->assertSessionHas('toast', 'Groups reordered.');

    expect($this->admin->noteGroups()->ordered()->pluck('id')->all())->toBe([$first->id, $second->id, $third->id]);
});

test('the notes index filters by group or ungrouped and passes the groups', function () {
    $work = NoteGroup::factory()->for($this->admin)->create(['name' => 'Work', 'position' => 0]);
    $home = NoteGroup::factory()->for($this->admin)->create(['name' => 'Home', 'position' => 1]);
    $foreign = NoteGroup::factory()->create();
    $grouped = Note::factory()->inGroup($work)->create(['title' => 'Grouped note']);
    $shared = Note::factory()->inGroup($home, $work)->create(['title' => 'Shared note']);
    $homeOnly = Note::factory()->inGroup($home)->create(['title' => 'Home note']);
    $loose = Note::factory()->for($this->admin)->create(['title' => 'Loose note']);
    Note::factory()->for($this->admin)->create()->delete();

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['group' => $work->id]))
        ->assertSuccessful()
        ->assertViewHas('group', fn (?NoteGroup $group) => $group?->is($work))
        ->assertViewHas('ungroupedOnly', false)
        ->assertViewHas('ungroupedCount', 1)
        ->assertViewHas('groups', fn ($groups) => $groups->pluck('id')->all() === [$work->id, $home->id] && $groups->pluck('notes_count')->all() === [2, 2])
        ->assertViewHas('notes', fn ($notes) => $notes->pluck('id')->sort()->values()->all() === [$grouped->id, $shared->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['group' => $home->id]))
        ->assertViewHas('notes', fn ($notes) => $notes->pluck('id')->sort()->values()->all() === [$shared->id, $homeOnly->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['group' => 'none']))
        ->assertViewHas('group', null)
        ->assertViewHas('ungroupedOnly', true)
        ->assertViewHas('notes', fn ($notes) => $notes->pluck('id')->all() === [$loose->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.notes.index', ['group' => $foreign->id]))
        ->assertViewHas('group', null)
        ->assertViewHas('notes', fn ($notes) => $notes->count() === 4);
});

test('the notes index loads every card’s groups in a fixed number of queries', function () {
    $groups = NoteGroup::factory()->for($this->admin)->count(3)->sequence(fn ($sequence) => ['position' => $sequence->index])->create();
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get(route('admin.notes.index'))->assertSuccessful();

        return count(DB::getQueryLog());
    };

    Note::factory()->inGroup(...$groups)->create();
    Note::factory()->inGroup($groups[0])->pinned()->create();
    $countQueries(); // Warms the per-request caches (languages, permissions, settings).
    $baseline = $countQueries();
    Note::factory()->inGroup(...$groups)->count(5)->create();
    Note::factory()->inGroup($groups[1])->pinned()->count(2)->create();

    expect($countQueries())->toBe($baseline);
});

test('a note takes its colour from its first group in the owner’s order', function () {
    $group = NoteGroup::factory()->for($this->admin)->color(NoteColor::Purple)->create(['name' => 'Ideas', 'position' => 0]);
    $second = NoteGroup::factory()->for($this->admin)->color(NoteColor::Yellow)->create(['name' => 'Later', 'position' => 1]);
    $note = Note::factory()->inGroup($second, $group)->create();

    $this->actingAs($this->admin)
        ->putJson(route('admin.notes.update', $note), ['title' => 'Still grouped'])
        ->assertJsonPath('note.color', 'purple')
        ->assertJsonPath('note.color_label', 'Purple')
        ->assertJsonPath('note.groups', [
            ['id' => $group->id, 'name' => 'Ideas', 'color' => 'purple'],
            ['id' => $second->id, 'name' => 'Later', 'color' => 'yellow'],
        ]);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.reorder'), ['ids' => [$second->id, $group->id]])
        ->assertSuccessful();

    expect($note->fresh()->effectiveColor())->toBe(NoteColor::Yellow);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.reorder'), ['ids' => [$group->id, $second->id]])
        ->assertSuccessful();

    $this->actingAs($this->admin)
        ->patchJson(route('admin.note-groups.update', $group), ['name' => 'Ideas', 'color' => 'orange'])
        ->assertSuccessful();

    expect($note->fresh()->effectiveColor())->toBe(NoteColor::Orange);
});

test('force deleting a user deletes their groups', function () {
    $owner = User::factory()->role(Role::Developer)->create();
    NoteGroup::factory()->for($owner)->count(2)->create();
    $kept = NoteGroup::factory()->for($this->admin)->create();

    $owner->forceDelete();

    expect(NoteGroup::query()->pluck('id')->all())->toBe([$kept->id]);
});
