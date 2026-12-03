<?php

namespace Tests\Feature;

use App\Analysis\TranscriptParser;
use Tests\TestCase;

class TranscriptParserTest extends TestCase
{
    public function test_it_reads_speaker_labels_and_keeps_original_line_numbers(): void
    {
        $lines = (new TranscriptParser)->parse("Sara: Hello all.\n\n\nOmar: Hi.\nno label here");

        $this->assertCount(3, $lines);
        $this->assertSame([1, 'Sara', 'Hello all.'], [$lines[0]->number, $lines[0]->speaker, $lines[0]->text]);
        $this->assertSame([4, 'Omar', 'Hi.'], [$lines[1]->number, $lines[1]->speaker, $lines[1]->text]);
        $this->assertSame([5, null, 'no label here'], [$lines[2]->number, $lines[2]->speaker, $lines[2]->text]);
    }

    public function test_it_handles_timestamps_bullets_and_markdown_bold(): void
    {
        $lines = (new TranscriptParser)->parse("[00:12:03] Sara Ahmed: One\n(10:02) Omar: Two\nMona (10:03): Three\n- Hana: Four\n**Karim:** Five\n00:15 Lina: Six");

        $this->assertSame(
            ['Sara Ahmed', 'Omar', 'Mona', 'Hana', 'Karim', 'Lina'],
            array_map(fn ($l) => $l->speaker, $lines),
        );
        $this->assertSame(['One', 'Two', 'Three', 'Four', 'Five', 'Six'], array_map(fn ($l) => $l->text, $lines));
    }

    public function test_reserved_labels_are_notes_not_speakers(): void
    {
        $lines = (new TranscriptParser)->parse("Action item: Sara will send the deck\nDecision: use Stripe\nAgenda: pricing");

        foreach ($lines as $line) {
            $this->assertNull($line->speaker);
        }
        $this->assertSame('Action item: Sara will send the deck', $lines[0]->text);
    }

    public function test_a_long_prefix_is_not_taken_for_a_speaker(): void
    {
        $lines = (new TranscriptParser)->parse('Here is what we agreed on after the long discussion: ship it');

        $this->assertNull($lines[0]->speaker);
    }

    public function test_webvtt_noise_is_skipped(): void
    {
        $vtt = "WEBVTT\n\n1\n00:00:01.000 --> 00:00:04.000\nSara: I'll send it.\n\n2\n00:00:05.000 --> 00:00:07.000\nOmar: Thanks.";
        $lines = (new TranscriptParser)->parse($vtt);

        $this->assertCount(2, $lines);
        $this->assertSame(5, $lines[0]->number);
        $this->assertSame('Sara', $lines[0]->speaker);
    }

    public function test_arabic_speakers_and_bom_and_crlf(): void
    {
        $lines = (new TranscriptParser)->parse("\xEF\xBB\xBFمنى: أهلا\r\nأحمد: تمام\r\n");

        $this->assertCount(2, $lines);
        $this->assertSame('منى', $lines[0]->speaker);
        $this->assertSame('أحمد', $lines[1]->speaker);
        $this->assertSame(2, $lines[1]->number);
    }
}
