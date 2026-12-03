<?php

namespace Tests\Feature;

use App\Analysis\AnalyzedItem;
use App\Analysis\RuleBasedAnalyzer;
use App\Analysis\TranscriptParser;
use App\Enums\ItemKind;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class RuleBasedAnalyzerTest extends TestCase
{
    /** @return list<AnalyzedItem> */
    private function analyze(string $transcript, array $participants = [], string $date = '2026-12-02'): array
    {
        $lines = (new TranscriptParser)->parse($transcript);

        return (new RuleBasedAnalyzer)->analyze($lines, CarbonImmutable::parse($date), $participants);
    }

    private function only(array $items, ItemKind $kind): array
    {
        return array_values(array_filter($items, fn ($i) => $i->kind === $kind));
    }

    public function test_a_clear_assignment_gets_the_right_owner_and_due_date(): void
    {
        $items = $this->analyze('Sara: Omar will send the contract by Friday.', ['Sara', 'Omar']);

        $this->assertCount(1, $items);
        $this->assertSame(ItemKind::Action, $items[0]->kind);
        $this->assertSame('Omar', $items[0]->owner);
        $this->assertSame('2026-12-04', $items[0]->dueDate->toDateString());
        $this->assertSame('by Friday', $items[0]->duePhrase);
        $this->assertSame(1, $items[0]->sourceLine);
    }

    public function test_a_first_person_commitment_is_owned_by_the_speaker(): void
    {
        $items = $this->analyze("Sara: Morning.\nOmar: I'll update the API spec tomorrow.", ['Sara', 'Omar']);

        $this->assertCount(1, $items);
        $this->assertSame('Omar', $items[0]->owner);
        $this->assertSame('2026-12-03', $items[0]->dueDate->toDateString());
        $this->assertSame(2, $items[0]->sourceLine);
    }

    public function test_an_unattributed_commitment_stays_unassigned(): void
    {
        $items = $this->analyze("Sara: We need to update the pricing page by Friday.\nOmar: Someone should email the vendor.\nMona: You should check the invoice.", ['Sara', 'Omar', 'Mona']);

        $this->assertCount(3, $items);
        foreach ($items as $item) {
            $this->assertSame(ItemKind::Action, $item->kind);
            $this->assertNull($item->owner, $item->text);
        }
        $this->assertSame('2026-12-04', $items[0]->dueDate->toDateString());
    }

    public function test_a_named_person_is_matched_by_first_name_to_the_full_participant_name(): void
    {
        $items = $this->analyze('Sara Ahmed: Omar will book the room.', ['Sara Ahmed', 'Omar Khaled']);

        $this->assertSame('Omar Khaled', $items[0]->owner);
    }

    public function test_a_vocative_request_to_a_named_person_is_assigned_to_them(): void
    {
        $items = $this->analyze('Sara: Mona, can you review the copy before next Tuesday?', ['Sara', 'Mona']);

        $this->assertCount(1, $items);
        $this->assertSame(ItemKind::Action, $items[0]->kind);
        $this->assertSame('Mona', $items[0]->owner);
        $this->assertSame('2026-12-08', $items[0]->dueDate->toDateString());
    }

    public function test_a_named_request_that_the_person_confirms_is_one_item_not_two(): void
    {
        $items = $this->analyze("Sara: Mona, can you review the copy?\nMona: Sure, I'll have it reviewed by Monday.", ['Sara', 'Mona']);

        $this->assertCount(1, $items);
        $this->assertSame('Mona', $items[0]->owner);
        $this->assertSame(2, $items[0]->sourceLine);
        $this->assertSame('2026-12-07', $items[0]->dueDate->toDateString());
    }

    public function test_an_explicit_action_label_assigns_the_owner(): void
    {
        $items = $this->analyze('Action item: Omar - prepare the launch checklist', ['Omar']);

        $this->assertSame('Omar', $items[0]->owner);
    }

    public function test_a_decision_is_a_decision_and_not_an_action(): void
    {
        $items = $this->analyze("Omar: We decided to go with Stripe for payments.\nSara: Agreed, the plan is to launch in January.", ['Sara', 'Omar']);

        $this->assertCount(2, $items);
        foreach ($items as $item) {
            $this->assertSame(ItemKind::Decision, $item->kind);
            $this->assertNull($item->owner);
            $this->assertNull($item->dueDate);
        }
    }

    public function test_a_decision_that_assigns_someone_is_an_action(): void
    {
        $items = $this->analyze('Sara: We agreed that Omar will send the deck by Friday.', ['Sara', 'Omar']);

        $this->assertSame(ItemKind::Action, $items[0]->kind);
        $this->assertSame('Omar', $items[0]->owner);
    }

    public function test_an_open_question_is_not_turned_into_an_action(): void
    {
        $items = $this->analyze("Mona: Who is going to own the refund policy wording?\nOmar: What should we do about the invoices?", ['Mona', 'Omar']);

        $this->assertCount(2, $items);
        foreach ($items as $item) {
            $this->assertSame(ItemKind::Question, $item->kind);
            $this->assertNull($item->owner);
            $this->assertNull($item->dueDate);
        }
    }

    public function test_an_unresolved_statement_is_an_open_question(): void
    {
        $items = $this->analyze('Omar: Not sure yet, we still need to figure out who signs off on refunds.', ['Omar']);

        $this->assertCount(1, $items);
        $this->assertSame(ItemKind::Question, $items[0]->kind);
    }

    public function test_a_question_that_a_colleague_answers_with_a_decision_is_not_open(): void
    {
        $items = $this->analyze("Sara: Should we use Postgres?\nOmar: Yes, let's go with Postgres.", ['Sara', 'Omar']);

        $this->assertCount(1, $items);
        $this->assertSame(ItemKind::Decision, $items[0]->kind);
        $this->assertSame(2, $items[0]->sourceLine);
    }

    public function test_an_unrelated_decision_does_not_close_an_open_statement(): void
    {
        $items = $this->analyze("Omar: Not sure yet, we still need to figure out who signs off.\nSara: Agreed, the plan is to launch in January.", ['Sara', 'Omar']);

        $this->assertCount(1, $this->only($items, ItemKind::Decision));
        $this->assertCount(1, $this->only($items, ItemKind::Question));
    }

    public function test_a_request_question_with_a_bare_yes_assigns_the_person_who_agreed(): void
    {
        $items = $this->analyze("Sara: Can you send the budget by Friday?\nOmar: Sure.", ['Sara', 'Omar']);

        $this->assertCount(1, $items);
        $this->assertSame(ItemKind::Action, $items[0]->kind);
        $this->assertSame('Omar', $items[0]->owner);
        $this->assertSame('2026-12-04', $items[0]->dueDate->toDateString());
        $this->assertSame(1, $items[0]->sourceLine);
    }

    public function test_a_request_question_answered_with_a_commitment_gives_one_item(): void
    {
        $items = $this->analyze("Sara: Can you send the budget?\nOmar: Sure, I'll send it Friday.", ['Sara', 'Omar']);

        $this->assertCount(1, $items);
        $this->assertSame('Omar', $items[0]->owner);
        $this->assertSame(2, $items[0]->sourceLine);
        $this->assertSame('2026-12-04', $items[0]->dueDate->toDateString());
    }

    public function test_an_unanswered_request_question_stays_an_open_question(): void
    {
        $items = $this->analyze("Sara: Could you look at the invoices?\nOmar: Hmm, what invoices?", ['Sara', 'Omar']);

        $this->assertCount(2, $items);
        $this->assertSame(ItemKind::Question, $items[0]->kind);
        $this->assertNull($items[0]->owner);
    }

    public function test_small_talk_and_past_tense_produce_nothing(): void
    {
        $items = $this->analyze("Sara: Good morning everyone.\nOmar: Last week I sent the report to finance.\nSara: Thanks, let's go through the agenda.", ['Sara', 'Omar']);

        $this->assertSame([], $items);
    }

    public function test_each_item_points_at_its_original_source_line(): void
    {
        $items = $this->analyze("Sara: Hello.\n\n\nOmar: I'll fix the login bug.\n\nSara: We decided to postpone the redesign.\nMona: Who owns QA?", ['Sara', 'Omar', 'Mona']);

        $this->assertSame([4, 6, 7], array_map(fn ($i) => $i->sourceLine, $items));
        $this->assertSame(
            [ItemKind::Action, ItemKind::Decision, ItemKind::Question],
            array_map(fn ($i) => $i->kind, $items),
        );
    }

    public function test_an_arabic_transcript_yields_items_with_owners_and_dates(): void
    {
        $items = $this->analyze(
            "منى: صباح الخير.\nأحمد: أنا هبعت التقرير بكرة.\nمنى: سارة هتجهز العرض الأسبوع الجاي.\nمنى: قررنا نأجل الإطلاق.\nأحمد: مين هيتكلم مع العميل؟\nمنى: لازم نراجع الميزانية قبل نهاية الشهر.",
            ['منى', 'أحمد', 'سارة'],
        );

        $this->assertCount(5, $items);
        $this->assertSame([ItemKind::Action, ItemKind::Action, ItemKind::Decision, ItemKind::Question, ItemKind::Action], array_map(fn ($i) => $i->kind, $items));
        $this->assertSame('أحمد', $items[0]->owner);
        $this->assertSame('2026-12-03', $items[0]->dueDate->toDateString());
        $this->assertSame('سارة', $items[1]->owner);
        $this->assertSame('2026-12-11', $items[1]->dueDate->toDateString());
        $this->assertNull($items[4]->owner);
        $this->assertSame('2026-12-31', $items[4]->dueDate->toDateString());
    }

    public function test_an_arabic_name_with_hamza_matches_however_it_is_spelled(): void
    {
        $items = $this->analyze('منى: أحمد هيبعت الملف.', ['أحمد']);

        $this->assertSame('أحمد', $items[0]->owner);
    }

    public function test_empty_input_gives_no_items(): void
    {
        $this->assertSame([], (new RuleBasedAnalyzer)->analyze([], CarbonImmutable::parse('2026-12-02'), []));
    }

    public function test_the_analyzer_is_deterministic(): void
    {
        $text = "Sara: I'll send it tomorrow.\nOmar: We decided to ship.\nMona: Who owns QA?";

        $this->assertEquals($this->analyze($text), $this->analyze($text));
    }
}
