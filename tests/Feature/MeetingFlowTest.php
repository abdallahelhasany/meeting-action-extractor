<?php

namespace Tests\Feature;

use App\Models\ExtractedItem;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\BuildsMeetings;
use Tests\TestCase;

class MeetingFlowTest extends TestCase
{
    use BuildsMeetings;
    use RefreshDatabase;

    private const TRANSCRIPT = "Sara: Morning.\nOmar: I'll send the API spec by Friday.\nSara: We decided to go with card payments only.\nMona: Who owns the refund wording?\nSara: We need to update the pricing page.";

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/meetings')->assertRedirect('/login');
        $this->post('/meetings', [])->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_pasting_a_transcript_stores_lines_and_extracts_items(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/meetings', [
            'title' => 'Checkout sync',
            'meeting_date' => '2026-12-02',
            'participants' => 'Sara, Omar, Mona',
            'transcript' => self::TRANSCRIPT,
        ]);

        $meeting = Meeting::firstOrFail();
        $response->assertRedirect(route('meetings.show', $meeting));
        $this->assertSame($user->id, $meeting->user_id);
        $this->assertSame(['Sara', 'Omar', 'Mona'], $meeting->participants);
        $this->assertSame('done', $meeting->analysis_status);
        $this->assertSame('local-rules', $meeting->analyzer);
        $this->assertSame(5, $meeting->lines()->count());
        $this->assertSame(['action', 'decision', 'question', 'action'], $meeting->items()->orderBy('source_line')->get()->map(fn ($i) => $i->kind->value)->all());
    }

    public function test_uploading_a_text_file_works_and_remembers_the_file_name(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('standup.txt', "Omar: I'll fix the login bug tomorrow.\n");

        $this->actingAs($user)->post('/meetings', [
            'title' => 'Standup',
            'meeting_date' => '2026-12-02',
            'transcript_file' => $file,
        ])->assertSessionHasNoErrors();

        $meeting = Meeting::firstOrFail();
        $this->assertSame('standup.txt', $meeting->source_name);
        $this->assertSame(1, $meeting->items()->count());
        $this->assertSame('2026-12-03', $meeting->items()->first()->due_date->toDateString());
    }

    public function test_pasted_text_wins_over_an_uploaded_file(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/meetings', [
            'title' => 'Both',
            'meeting_date' => '2026-12-02',
            'transcript' => "Sara: I'll write the notes.",
            'transcript_file' => UploadedFile::fake()->createWithContent('x.txt', "Omar: I'll do something else."),
        ]);

        $this->assertSame('Sara', Meeting::firstOrFail()->items()->first()->owner);
    }

    public function test_validation_rejects_bad_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/meetings', ['title' => '', 'meeting_date' => 'tomorrow', 'transcript' => 'x'])
            ->assertSessionHasErrors(['title', 'meeting_date']);

        $this->actingAs($user)->post('/meetings', ['title' => 'T', 'meeting_date' => '2026-12-02'])
            ->assertSessionHasErrors('transcript');

        $this->actingAs($user)->post('/meetings', ['title' => 'T', 'meeting_date' => '2026-12-02', 'transcript' => "  \n "])
            ->assertSessionHasErrors('transcript');

        $this->actingAs($user)->post('/meetings', [
            'title' => 'T', 'meeting_date' => '2026-12-02',
            'transcript_file' => UploadedFile::fake()->createWithContent('t.exe', 'Sara: hi'),
        ])->assertSessionHasErrors('transcript_file');

        $this->actingAs($user)->post('/meetings', [
            'title' => 'T', 'meeting_date' => '2026-12-02',
            'transcript_file' => UploadedFile::fake()->createWithContent('t.txt', "\xFF\xFE\xFA bad bytes"),
        ])->assertSessionHasErrors('transcript_file');

        $this->assertSame(0, Meeting::count());
    }

    public function test_the_show_page_places_each_item_beside_its_source_line(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);

        $this->actingAs($user)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('Line 2')
            ->assertSee("I'll send the API spec by Friday.")
            ->assertSee('href="#line-2"', false)
            ->assertSee('id="line-2"', false)
            ->assertSee('Owner: ', false)
            ->assertSee('Unassigned')
            ->assertSee('Abdallah Elhasany | عبدالله الحسني');
    }

    public function test_the_index_lists_only_my_meetings(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->meetingFor($me, self::TRANSCRIPT, title: 'Mine');
        $this->meetingFor($other, self::TRANSCRIPT, title: 'Theirs');

        $this->actingAs($me)->get('/meetings')->assertOk()->assertSee('Mine')->assertDontSee('Theirs');
    }

    public function test_another_users_meeting_is_forbidden_everywhere(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $meeting = $this->meetingFor($owner, self::TRANSCRIPT);
        $item = $meeting->items()->first();

        $this->actingAs($intruder);
        $this->get(route('meetings.show', $meeting))->assertForbidden();
        $this->get(route('meetings.export.csv', $meeting))->assertForbidden();
        $this->get(route('meetings.export.md', $meeting))->assertForbidden();
        $this->post(route('meetings.analyze', $meeting))->assertForbidden();
        $this->delete(route('meetings.destroy', $meeting))->assertForbidden();
        $this->post(route('items.store', $meeting), ['kind' => 'action', 'text' => 'x'])->assertForbidden();
        $this->patch(route('items.update', $item), ['text' => 'hijacked'])->assertForbidden();
        $this->delete(route('items.destroy', $item))->assertForbidden();

        $this->assertSame(1, Meeting::count());
        $this->assertNotSame('hijacked', $item->fresh()->text);
        $this->assertNull($item->fresh()->deleted_at);
    }

    public function test_editing_an_owner_persists_and_marks_the_item_as_edited(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT, participants: 'Sara, Omar, Mona');
        $item = $meeting->items()->where('source_line', 5)->firstOrFail();
        $this->assertNull($item->owner);
        $this->assertFalse($item->is_edited);

        $this->actingAs($user)->patch(route('items.update', $item), [
            'text' => $item->text,
            'owner' => 'Mona',
            'due_date' => '2026-12-10',
        ])->assertRedirect();

        $item->refresh();
        $this->assertSame('Mona', $item->owner);
        $this->assertSame('2026-12-10', $item->due_date->toDateString());
        $this->assertTrue($item->is_edited);
        $this->assertFalse($item->isManual());
        $this->assertSame(['text' => $item->text, 'owner' => null, 'due_date' => null, 'due_phrase' => null], $item->original);

        $this->get(route('meetings.show', $meeting))->assertSee('Edited')->assertSee('Extracted as:');
    }

    public function test_a_second_edit_keeps_the_original_extraction_snapshot(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $item = $meeting->items()->where('source_line', 2)->firstOrFail();
        $this->assertSame('Omar', $item->owner);
        $this->assertSame('2026-12-04', $item->due_date->toDateString());

        $this->actingAs($user)->patch(route('items.update', $item), ['text' => $item->text, 'owner' => 'Sara', 'due_date' => '2026-12-04']);
        $this->actingAs($user)->patch(route('items.update', $item), ['text' => $item->text, 'owner' => 'Mona', 'due_date' => '2026-12-09']);

        $item->refresh();
        $this->assertSame('Mona', $item->owner);
        $this->assertSame('Omar', $item->original['owner']);
        $this->assertSame('2026-12-04', $item->original['due_date']);
        $this->assertSame('by Friday', $item->original['due_phrase']);
        $this->assertNull($item->due_phrase, 'the phrase no longer explains a hand-set date');
    }

    public function test_saving_without_changes_does_not_mark_an_item_edited(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $item = $meeting->items()->where('source_line', 2)->firstOrFail();

        $this->actingAs($user)->patch(route('items.update', $item), [
            'text' => $item->text, 'owner' => $item->owner, 'due_date' => $item->due_date->toDateString(),
        ]);

        $this->assertFalse($item->fresh()->is_edited);
        $this->assertNull($item->fresh()->original);
    }

    public function test_clearing_the_owner_makes_the_action_unassigned(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $item = $meeting->items()->where('source_line', 2)->firstOrFail();

        $this->actingAs($user)->patch(route('items.update', $item), ['text' => $item->text, 'owner' => '', 'due_date' => '']);

        $item->refresh();
        $this->assertNull($item->owner);
        $this->assertNull($item->due_date);
        $this->assertTrue($item->is_edited);
    }

    public function test_decisions_can_have_their_text_edited_but_not_an_owner(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $decision = $meeting->items()->where('kind', 'decision')->firstOrFail();

        $this->actingAs($user)->patch(route('items.update', $decision), ['text' => 'Cards only at launch', 'owner' => 'Sara']);

        $decision->refresh();
        $this->assertSame('Cards only at launch', $decision->text);
        $this->assertNull($decision->owner);
        $this->assertTrue($decision->is_edited);
    }

    public function test_edit_validation(): void
    {
        $user = User::factory()->create();
        $item = $this->meetingFor($user, self::TRANSCRIPT)->items()->first();

        $this->actingAs($user)->patch(route('items.update', $item), ['text' => '', 'due_date' => 'soon'])
            ->assertSessionHasErrors(['text', 'due_date']);
    }

    public function test_removing_an_item_keeps_the_transcript_and_can_be_undone(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $item = $meeting->items()->where('source_line', 5)->firstOrFail();
        $lines = $meeting->lines()->count();
        $items = $meeting->items()->count();

        $this->actingAs($user)->delete(route('items.destroy', $item))->assertRedirect();

        $this->assertSoftDeleted('extracted_items', ['id' => $item->id]);
        $this->assertSame($items - 1, $meeting->items()->count());
        $this->assertSame($lines, $meeting->lines()->count());
        $this->assertSame(self::TRANSCRIPT, $meeting->fresh()->transcript);
        $this->actingAs($user)->get(route('meetings.show', $meeting))->assertSee('Removed items (1)');

        $this->actingAs($user)->post(route('items.restore', $item))->assertRedirect();
        $this->assertNull($item->fresh()->deleted_at);
        $this->assertSame($items, $meeting->items()->count());
    }

    public function test_adding_a_missed_item_marks_it_as_added_by_hand(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);

        $this->actingAs($user)->post(route('items.store', $meeting), [
            'kind' => 'action', 'text' => 'Call the bank', 'owner' => ' Mona ', 'due_date' => '2026-12-09', 'source_line' => '4',
        ])->assertRedirect();

        $item = ExtractedItem::where('text', 'Call the bank')->firstOrFail();
        $this->assertSame('manual', $item->origin);
        $this->assertFalse($item->is_edited);
        $this->assertSame('Mona', $item->owner);
        $this->assertSame(4, $item->source_line);
        $this->actingAs($user)->get(route('meetings.show', $meeting))->assertSee('Added by you');
    }

    public function test_a_manual_item_must_point_at_a_real_line_and_a_real_kind(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);

        $this->actingAs($user)->post(route('items.store', $meeting), ['kind' => 'action', 'text' => 'x', 'source_line' => 99])
            ->assertSessionHasErrors('source_line');
        $this->actingAs($user)->post(route('items.store', $meeting), ['kind' => 'idea', 'text' => 'x'])
            ->assertSessionHasErrors('kind');
        $this->actingAs($user)->post(route('items.store', $meeting), ['kind' => 'decision', 'text' => ''])
            ->assertSessionHasErrors('text');
    }

    public function test_a_manual_item_cannot_cite_another_meetings_line(): void
    {
        $user = User::factory()->create();
        $short = $this->meetingFor($user, "Sara: I'll write it.");
        $this->meetingFor($user, self::TRANSCRIPT);

        $this->actingAs($user)->post(route('items.store', $short), ['kind' => 'action', 'text' => 'x', 'source_line' => 5])
            ->assertSessionHasErrors('source_line');
    }

    public function test_rerunning_the_analysis_never_overwrites_the_users_work(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $edited = $meeting->items()->where('source_line', 2)->firstOrFail();
        $removed = $meeting->items()->where('source_line', 5)->firstOrFail();

        $this->actingAs($user)->patch(route('items.update', $edited), ['text' => $edited->text, 'owner' => 'Mona', 'due_date' => '2026-12-09']);
        $this->actingAs($user)->delete(route('items.destroy', $removed));
        $this->actingAs($user)->post(route('items.store', $meeting), ['kind' => 'action', 'text' => 'Manual task']);
        $total = $meeting->items()->count();

        $this->actingAs($user)->post(route('meetings.analyze', $meeting))->assertSessionHas('status');

        $this->assertSame('Mona', $edited->fresh()->owner);
        $this->assertSoftDeleted('extracted_items', ['id' => $removed->id]);
        $this->assertSame($total, $meeting->items()->count(), 'no duplicates, nothing resurrected');
        $this->assertSame(1, $meeting->items()->where('text', 'Manual task')->count());
        $this->assertSame(1, $meeting->items()->where('source_line', 2)->where('kind', 'action')->count());
    }

    public function test_deleting_a_meeting_removes_its_lines_and_items(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);

        $this->actingAs($user)->delete(route('meetings.destroy', $meeting))->assertRedirect(route('meetings.index'));

        $this->assertDatabaseCount('meetings', 0);
        $this->assertDatabaseCount('meeting_lines', 0);
        $this->assertDatabaseCount('extracted_items', 0);
    }

    public function test_unknown_routes_render_the_themed_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/nope')
            ->assertNotFound()
            ->assertSee('We could not find that page.');
    }
}
