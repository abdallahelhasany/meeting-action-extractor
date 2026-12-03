<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MeetingExporter;
use App\Services\MeetingSummary;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMeetings;
use Tests\TestCase;

class SummaryAndExportTest extends TestCase
{
    use BuildsMeetings;
    use RefreshDatabase;

    private const TRANSCRIPT = "Omar: I'll send the API spec by Friday.\nSara: I'll book the room tomorrow.\nSara: Omar will fix the login bug by end of next week.\nMona: We decided to go with cards only.\nMona: Who owns the refund wording?\nSara: We need to update the pricing page.";

    public function test_the_summary_counts_by_owner_and_finds_the_nearest_due_date(): void
    {
        $meeting = $this->meetingFor(User::factory()->create(), self::TRANSCRIPT, participants: 'Sara, Omar, Mona');

        $summary = app(MeetingSummary::class)->for($meeting, CarbonImmutable::parse('2026-12-02'));

        $this->assertSame(4, $summary['actions']);
        $this->assertSame(1, $summary['decisions']);
        $this->assertSame(1, $summary['questions']);
        $this->assertSame(['Omar' => 2, 'Sara' => 1, 'Unassigned' => 1], $summary['byOwner']->all());
        $this->assertSame('2026-12-03', $summary['nearestDue']->due_date->toDateString());
        $this->assertSame(2, $summary['nearestDue']->source_line);
    }

    public function test_the_nearest_due_date_ignores_dates_in_the_past_and_removed_items(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);

        $summary = app(MeetingSummary::class);
        $this->assertSame('2026-12-04', $summary->for($meeting, CarbonImmutable::parse('2026-12-04'))['nearestDue']->due_date->toDateString());

        $this->assertNull($summary->for($meeting, CarbonImmutable::parse('2027-01-01'))['nearestDue']);

        $meeting->items()->where('source_line', 2)->first()->delete();
        $after = $summary->for($meeting, CarbonImmutable::parse('2026-12-02'));
        $this->assertSame(3, $after['actions']);
        $this->assertSame('2026-12-04', $after['nearestDue']->due_date->toDateString());
    }

    public function test_the_summary_with_no_items_is_empty_not_an_error(): void
    {
        $meeting = $this->meetingFor(User::factory()->create(), 'Sara: Good morning.');

        $summary = app(MeetingSummary::class)->for($meeting);

        $this->assertSame(0, $summary['actions']);
        $this->assertTrue($summary['byOwner']->isEmpty());
        $this->assertNull($summary['nearestDue']);
    }

    public function test_the_csv_export_contains_every_item_with_its_source_line(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT, title: 'Checkout sync');

        $response = $this->actingAs($user)->get(route('meetings.export.csv', $meeting));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('checkout-sync-2026-12-02.csv', $response->headers->get('Content-Disposition'));

        $body = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $rows = array_map('str_getcsv', array_filter(explode("\n", substr($body, 3))));
        $this->assertSame(MeetingExporter::csvHeader(), $rows[0]);
        $this->assertCount(7, $rows);

        $byLine = collect(array_slice($rows, 1))->keyBy(fn ($r) => $r[5]);
        $this->assertSame('action', $byLine['1'][0]);
        $this->assertSame('Omar', $byLine['1'][2]);
        $this->assertSame('2026-12-04', $byLine['1'][3]);
        $this->assertSame('by Friday', $byLine['1'][4]);
        $this->assertSame("Omar: I'll send the API spec by Friday.", $byLine['1'][6]);
        $this->assertSame('extracted', $byLine['1'][7]);
        $this->assertSame('no', $byLine['1'][8]);
        $this->assertSame('decision', $byLine['4'][0]);
        $this->assertSame('question', $byLine['5'][0]);
        $this->assertSame('', $byLine['6'][2], 'unassigned owner is blank');
    }

    public function test_the_csv_shows_edits_manual_items_and_leaves_out_removed_ones(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT);
        $edited = $meeting->items()->where('source_line', 1)->first();
        $this->actingAs($user)->patch(route('items.update', $edited), ['text' => $edited->text, 'owner' => 'Mona', 'due_date' => '2026-12-04']);
        $meeting->items()->where('source_line', 6)->first()->delete();
        $this->actingAs($user)->post(route('items.store', $meeting), ['kind' => 'action', 'text' => 'Call the bank', 'owner' => 'Sara']);

        $rows = array_map('str_getcsv', array_filter(explode("\n", substr($this->actingAs($user)->get(route('meetings.export.csv', $meeting))->getContent(), 3))));
        $text = collect($rows)->pluck(1)->all();

        $this->assertNotContains('We need to update the pricing page.', $text);
        $this->assertContains('Call the bank', $text);
        $editedRow = collect($rows)->firstWhere(5, '1');
        $this->assertSame(['Mona', 'yes'], [$editedRow[2], $editedRow[8]]);
        $manualRow = collect($rows)->firstWhere(1, 'Call the bank');
        $this->assertSame(['manual', 'no', ''], [$manualRow[7], $manualRow[8], $manualRow[5]]);
    }

    public function test_a_csv_cell_that_looks_like_a_formula_is_neutralised(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, 'Omar: I will handle it.');
        $item = $meeting->items()->firstOrFail();
        $this->actingAs($user)->patch(route('items.update', $item), ['text' => '=HYPERLINK("http://evil.test","x")', 'owner' => '+cmd', 'due_date' => '']);

        $csv = $this->actingAs($user)->get(route('meetings.export.csv', $meeting))->getContent();

        $this->assertStringContainsString("\"'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+cmd", $csv);
    }

    public function test_arabic_text_survives_the_csv_export(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, 'أحمد: أنا هبعت التقرير بكرة.', participants: 'أحمد');

        $csv = $this->actingAs($user)->get(route('meetings.export.csv', $meeting))->getContent();

        $this->assertStringContainsString('أنا هبعت التقرير بكرة.', $csv);
        $this->assertStringContainsString('أحمد', $csv);
    }

    public function test_the_markdown_export_is_a_checklist_with_decisions_and_questions(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, self::TRANSCRIPT, title: 'Checkout sync');

        $response = $this->actingAs($user)->get(route('meetings.export.md', $meeting));

        $response->assertOk();
        $this->assertStringContainsString('text/markdown', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('checkout-sync-2026-12-02.md', $response->headers->get('Content-Disposition'));

        $md = $response->getContent();
        $this->assertStringContainsString('# Checkout sync', $md);
        $this->assertStringContainsString('*Meeting date: 2026-12-02*', $md);
        $this->assertStringContainsString("- [ ] I'll send the API spec by Friday. (owner: Omar, due 2026-12-04) [line 1]", $md);
        $this->assertStringContainsString('- [ ] We need to update the pricing page. (owner: unassigned) [line 6]', $md);
        $this->assertStringContainsString("## Decisions\n\n- We decided", $md);
        $this->assertStringContainsString('## Open questions', $md);
        $this->assertStringContainsString('Who owns the refund wording?', $md);
        $this->assertSame(4, substr_count($md, '- [ ]'));
    }

    public function test_an_empty_meeting_exports_cleanly(): void
    {
        $user = User::factory()->create();
        $meeting = $this->meetingFor($user, 'Sara: Good morning.');

        $md = $this->actingAs($user)->get(route('meetings.export.md', $meeting))->getContent();
        $csv = $this->actingAs($user)->get(route('meetings.export.csv', $meeting))->getContent();

        $this->assertSame(3, substr_count($md, '_None._'));
        $this->assertCount(1, array_filter(explode("\n", substr($csv, 3))));
    }
}
