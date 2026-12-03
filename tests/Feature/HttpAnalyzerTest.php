<?php

namespace Tests\Feature;

use App\Analysis\AnalyzerException;
use App\Analysis\Contracts\TranscriptAnalyzer;
use App\Analysis\HttpAnalyzer;
use App\Analysis\RuleBasedAnalyzer;
use App\Analysis\TranscriptParser;
use App\Enums\ItemKind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsMeetings;
use Tests\TestCase;

class HttpAnalyzerTest extends TestCase
{
    use BuildsMeetings;
    use RefreshDatabase;

    private const TRANSCRIPT = "Sara: I'll send the budget Friday.\nOmar: We decided to use Stripe.\nMona: Who owns QA?";

    private function analyzer(): HttpAnalyzer
    {
        return new HttpAnalyzer('https://llm.example.test/v1/', 'secret-key', 'test-model', 5);
    }

    private function completion(array|string $content): array
    {
        return ['choices' => [['message' => ['content' => is_array($content) ? json_encode($content) : $content]]]];
    }

    private function analyzeWith(HttpAnalyzer $analyzer): array
    {
        $lines = (new TranscriptParser)->parse(self::TRANSCRIPT);

        return $analyzer->analyze($lines, CarbonImmutable::parse('2026-12-02'), ['Sara', 'Omar', 'Mona']);
    }

    public function test_it_maps_a_chat_completion_into_items(): void
    {
        Http::fake(['llm.example.test/*' => Http::response($this->completion(['items' => [
            ['kind' => 'action', 'text' => 'Send the budget', 'owner' => 'Sara', 'due_date' => '2026-12-04', 'due_phrase' => 'Friday', 'source_line' => 1, 'confidence' => 88],
            ['kind' => 'decision', 'text' => 'Use Stripe', 'owner' => 'Omar', 'due_date' => '2026-12-09', 'source_line' => 2, 'confidence' => 91],
            ['kind' => 'question', 'text' => 'Who owns QA?', 'source_line' => 3],
        ]]))]);

        $items = $this->analyzeWith($this->analyzer());

        $this->assertCount(3, $items);
        $this->assertSame(ItemKind::Action, $items[0]->kind);
        $this->assertSame('Sara', $items[0]->owner);
        $this->assertSame('2026-12-04', $items[0]->dueDate->toDateString());
        $this->assertSame('Friday', $items[0]->duePhrase);
        $this->assertSame(88, $items[0]->confidence);
        $this->assertNull($items[1]->owner, 'owner and due date only apply to actions');
        $this->assertNull($items[1]->dueDate);
        $this->assertSame(50, $items[2]->confidence);
    }

    public function test_it_posts_to_the_chat_completions_url_with_the_key_the_meeting_date_and_numbered_lines(): void
    {
        Http::fake(['*' => Http::response($this->completion(['items' => []]))]);

        $this->analyzeWith($this->analyzer());

        Http::assertSent(function (Request $request) {
            $body = $request->data();
            $user = $body['messages'][1]['content'];

            return $request->url() === 'https://llm.example.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer secret-key')
                && $body['model'] === 'test-model'
                && $body['temperature'] === 0
                && str_contains($user, 'Meeting date: 2026-12-02 (Wednesday)')
                && str_contains($user, '2 | Omar | We decided to use Stripe.')
                && str_contains($user, 'Participants: Sara, Omar, Mona');
        });
    }

    public function test_items_with_an_unknown_line_kind_or_empty_text_are_dropped(): void
    {
        Http::fake(['*' => Http::response($this->completion(['items' => [
            ['kind' => 'action', 'text' => 'Valid', 'source_line' => 1],
            ['kind' => 'action', 'text' => 'Invented line', 'source_line' => 99],
            ['kind' => 'action', 'text' => 'No line'],
            ['kind' => 'rumour', 'text' => 'Bad kind', 'source_line' => 2],
            ['kind' => 'action', 'text' => '  ', 'source_line' => 2],
            'not an object',
        ]]))]);

        $items = $this->analyzeWith($this->analyzer());

        $this->assertCount(1, $items);
        $this->assertSame('Valid', $items[0]->text);
    }

    public function test_an_invalid_date_is_discarded_not_guessed(): void
    {
        Http::fake(['*' => Http::response($this->completion(['items' => [
            ['kind' => 'action', 'text' => 'A', 'source_line' => 1, 'due_date' => '2026-02-31', 'due_phrase' => 'x'],
            ['kind' => 'action', 'text' => 'B', 'source_line' => 1, 'due_date' => 'next friday', 'due_phrase' => 'y'],
        ]]))]);

        $items = $this->analyzeWith($this->analyzer());

        $this->assertNull($items[0]->dueDate);
        $this->assertNull($items[0]->duePhrase);
        $this->assertNull($items[1]->dueDate);
    }

    public function test_json_wrapped_in_a_code_fence_is_accepted(): void
    {
        Http::fake(['*' => Http::response($this->completion("```json\n{\"items\":[{\"kind\":\"decision\",\"text\":\"Use Stripe\",\"source_line\":2}]}\n```"))]);

        $this->assertCount(1, $this->analyzeWith($this->analyzer()));
    }

    public function test_a_bare_list_is_accepted(): void
    {
        Http::fake(['*' => Http::response($this->completion([['kind' => 'decision', 'text' => 'Use Stripe', 'source_line' => 2]]))]);

        $this->assertCount(1, $this->analyzeWith($this->analyzer()));
    }

    public function test_a_response_that_is_not_json_fails_loudly(): void
    {
        Http::fake(['*' => Http::response($this->completion('Sure! Here are your tasks...'))]);

        $this->expectException(AnalyzerException::class);
        $this->expectExceptionMessage('not valid JSON');
        $this->analyzeWith($this->analyzer());
    }

    public function test_a_json_object_without_items_fails_loudly(): void
    {
        Http::fake(['*' => Http::response($this->completion(['tasks' => []]))]);

        $this->expectException(AnalyzerException::class);
        $this->analyzeWith($this->analyzer());
    }

    public function test_an_error_status_fails_loudly(): void
    {
        Http::fake(['*' => Http::response(['error' => 'rate limited'], 429)]);

        $this->expectException(AnalyzerException::class);
        $this->expectExceptionMessage('HTTP 429');
        $this->analyzeWith($this->analyzer());
    }

    public function test_an_empty_completion_fails_loudly(): void
    {
        Http::fake(['*' => Http::response(['choices' => []])]);

        $this->expectException(AnalyzerException::class);
        $this->analyzeWith($this->analyzer());
    }

    public function test_an_unconfigured_adapter_refuses_without_calling_the_network(): void
    {
        Http::fake();

        try {
            $this->analyzeWith(new HttpAnalyzer('', '', ''));
            $this->fail('Expected an AnalyzerException');
        } catch (AnalyzerException $e) {
            $this->assertStringContainsString('EXTRACTOR_HTTP_BASE_URL', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_the_default_driver_is_local_and_makes_no_http_call(): void
    {
        Http::fake();

        $this->assertInstanceOf(RuleBasedAnalyzer::class, app(TranscriptAnalyzer::class));
        $this->meetingFor(User::factory()->create(), self::TRANSCRIPT);

        Http::assertNothingSent();
    }

    public function test_the_http_driver_is_selected_by_config_and_drives_a_whole_meeting(): void
    {
        config([
            'extractor.driver' => 'http',
            'extractor.http.base_url' => 'https://llm.example.test/v1',
            'extractor.http.api_key' => 'k',
            'extractor.http.model' => 'm1',
        ]);
        Http::fake(['*' => Http::response($this->completion(['items' => [
            ['kind' => 'action', 'text' => 'Send the budget', 'owner' => 'Sara', 'due_date' => '2026-12-04', 'source_line' => 1],
        ]]))]);

        $meeting = $this->meetingFor(User::factory()->create(), self::TRANSCRIPT);

        $this->assertInstanceOf(HttpAnalyzer::class, app(TranscriptAnalyzer::class));
        $this->assertSame('done', $meeting->analysis_status);
        $this->assertSame('http:m1', $meeting->analyzer);
        $this->assertSame(1, $meeting->items()->count());
        $this->assertSame('Sara', $meeting->items()->first()->owner);
    }

    public function test_when_the_endpoint_fails_the_meeting_and_transcript_are_still_saved(): void
    {
        config([
            'extractor.driver' => 'http',
            'extractor.http.base_url' => 'https://llm.example.test/v1',
            'extractor.http.model' => 'm1',
        ]);
        Http::fake(['*' => Http::response('boom', 500)]);

        $meeting = $this->meetingFor(User::factory()->create(), self::TRANSCRIPT);

        $this->assertSame('failed', $meeting->analysis_status);
        $this->assertStringContainsString('HTTP 500', $meeting->analysis_error);
        $this->assertSame(3, $meeting->lines()->count());
        $this->assertSame(0, $meeting->items()->count());
    }
}
