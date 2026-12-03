<?php

namespace App\Analysis;

use App\Analysis\Contracts\TranscriptAnalyzer;
use App\Enums\ItemKind;
use Carbon\CarbonImmutable;

/**
 * Deterministic, offline analyzer. It is a set of line-level cue patterns for
 * decisions, commitments, assignments and open questions in English and Arabic,
 * name detection from the participant list plus speaker labels, and the explicit
 * RelativeDateParser. It is not a language model: it finds what its cues describe
 * and nothing else, and it never guesses an owner when the line does not name one.
 */
final class RuleBasedAnalyzer implements TranscriptAnalyzer
{
    private const B = '(?<![\p{L}\p{N}])';

    private const E = '(?![\p{L}\p{N}])';

    private const FILLER = '/^(?:(?:ok|okay|so|well|alright|right|yeah|yes|yep|sure|and|also|then|اوكي|تمام|طيب|يعني|اه|ايوه|خلاص)[,\s]+)+/u';

    private const ARABIC_STEMS = 'عمل|بعت|خلص|راجع|كلم|جهز|ظبط|شوف|حجز|كتب|سلم|نفذ|جرب|تابع|رتب|حدث|ابدا|بلغ|ارسل|رفع|خد|تواصل|اتصل|تاكد|سجل|حضر|نزل|كمل|صلح|اصلح|ضيف|حدد|نظم|عدل|قدم|ابلغ|اتاكد|ابعت|اتواصل|اشوف|اكلم';

    private const AFFIRMATIVE = '/^(?:sure|yes|yeah|yep|ok|okay|of course|no problem|will do|got it|ايوه|اه|تمام|حاضر|طبعا|ماشي|اكيد|ان شاء الله)(?![\p{L}\p{N}])/u';

    private const RESERVED_WORDS = ['action', 'todo', 'task', 'note', 'meeting', 'team', 'everyone', 'all'];

    private RelativeDateParser $dates;

    public function __construct(?RelativeDateParser $dates = null)
    {
        $this->dates = $dates ?? new RelativeDateParser((int) config('extractor.last_workday', 5));
    }

    public function name(): string
    {
        return 'local-rules';
    }

    public function analyze(array $lines, CarbonImmutable $meetingDate, array $participants): array
    {
        $names = $this->buildNames($lines, $participants);
        $classified = [];

        foreach ($lines as $i => $line) {
            $classified[$i] = $this->classify($line, $names);
        }

        $items = [];
        foreach ($lines as $i => $line) {
            $c = $classified[$i];
            if ($c === null) {
                continue;
            }

            $kind = $c['kind'];
            $owner = $c['owner'];

            if ($kind === 'request') {
                $reply = $this->nextOtherSpeaker($lines, $classified, $i);
                if ($reply !== null && $reply['class'] !== null && $reply['class']['kind'] === 'action') {
                    continue;
                }
                if ($reply !== null && preg_match(self::AFFIRMATIVE, $this->fold($this->clean($reply['line']->text))) === 1) {
                    $kind = 'action';
                    $owner = $this->canonical($reply['line']->speaker, $names);
                } else {
                    $kind = 'question';
                    $c['asked'] = true;
                }
            }

            if (($c['req'] ?? false) && isset($lines[$i + 1], $classified[$i + 1])
                && $classified[$i + 1]['kind'] === 'action'
                && $this->canonical($lines[$i + 1]->speaker, $names) === $owner) {
                continue;
            }

            if ($kind === 'question' && ($c['asked'] ?? false) && $this->answeredByDecision($lines, $classified, $i)) {
                continue;
            }

            $due = $kind === 'action' ? $this->dates->parse($c['text'], $meetingDate) : null;

            $items[] = new AnalyzedItem(
                kind: ItemKind::from($kind),
                text: $c['text'],
                owner: $kind === 'action' ? $owner : null,
                dueDate: $due?->date,
                duePhrase: $due?->phrase,
                sourceLine: $line->number,
                confidence: $c['confidence'],
            );
        }

        return $items;
    }

    /**
     * @param  list<TranscriptLine>  $lines
     * @param  list<string>  $participants
     * @return array<string, string> lower-cased alias => display name
     */
    private function buildNames(array $lines, array $participants): array
    {
        $display = [];
        foreach ($participants as $name) {
            $name = trim($name);
            if ($name !== '') {
                $display[] = $name;
            }
        }
        foreach ($lines as $line) {
            if ($line->speaker !== null) {
                $display[] = $line->speaker;
            }
        }

        $aliases = [];
        $counts = [];
        foreach (array_unique($display) as $name) {
            $aliases[$this->fold($name)] = $name;
            $first = preg_split('/\s+/u', $name)[0] ?? $name;
            if ($first !== $name && mb_strlen($first) >= 2) {
                $counts[$this->fold($first)][$name] = true;
            }
        }
        foreach ($counts as $alias => $owners) {
            if (count($owners) === 1 && ! isset($aliases[$alias])) {
                $aliases[$alias] = array_key_first($owners);
            }
        }

        foreach (array_keys($aliases) as $alias) {
            if (in_array($alias, self::RESERVED_WORDS, true) || mb_strlen($alias) < 2) {
                unset($aliases[$alias]);
            }
        }

        return $aliases;
    }

    private function canonical(?string $speaker, array $names): ?string
    {
        if ($speaker === null) {
            return null;
        }

        return $names[$this->fold($speaker)] ?? $speaker;
    }

    /** @return ?array{kind: string, text: string, owner: ?string, confidence: int, asked?: bool, req?: bool} */
    private function classify(TranscriptLine $line, array $names): ?array
    {
        $text = $this->clean($line->text);
        if ($text === '') {
            return null;
        }
        $folded = $this->fold($text);
        $speaker = $this->canonical($line->speaker, $names);
        $isQuestion = (bool) preg_match('/[?؟]["\')\s]*$/u', $text);
        $named = $this->namedAssignee($folded, $names);

        if (! $isQuestion && $this->matches($folded, $this->decisionCues())) {
            if ($named !== null) {
                return ['kind' => 'action', 'text' => $text, 'owner' => $named, 'confidence' => 80];
            }

            return ['kind' => 'decision', 'text' => $text, 'owner' => null, 'confidence' => 85];
        }

        if (! $isQuestion && $this->matches($folded, $this->openCues())) {
            return ['kind' => 'question', 'text' => $text, 'owner' => null, 'confidence' => 70, 'asked' => false];
        }

        if ($isQuestion) {
            if ($this->matches($folded, $this->requestCues())) {
                if ($named !== null) {
                    return ['kind' => 'action', 'text' => $text, 'owner' => $named, 'confidence' => 70, 'req' => true];
                }

                return ['kind' => 'request', 'text' => $text, 'owner' => null, 'confidence' => 60, 'asked' => true];
            }

            return ['kind' => 'question', 'text' => $text, 'owner' => null, 'confidence' => 75, 'asked' => true];
        }

        if ($named !== null) {
            return ['kind' => 'action', 'text' => $text, 'owner' => $named, 'confidence' => 90];
        }

        if ($this->matches($folded, $this->firstPersonCues())) {
            return ['kind' => 'action', 'text' => $text, 'owner' => $speaker, 'confidence' => $speaker === null ? 60 : 80];
        }

        if ($this->matches($folded, $this->needCues())) {
            return ['kind' => 'action', 'text' => $text, 'owner' => null, 'confidence' => 60];
        }

        return null;
    }

    private function clean(string $text): string
    {
        $text = TextNormalizer::stripMarks(trim($text));
        $folded = $this->fold($text);
        if (preg_match(self::FILLER, $folded, $m) === 1) {
            $text = trim(mb_substr($text, mb_strlen($m[0])));
        }

        return $text;
    }

    private function fold(string $text): string
    {
        return TextNormalizer::fold(TextNormalizer::stripMarks($text));
    }

    /** @param list<string> $patterns */
    private function matches(string $folded, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match('/'.$pattern.'/u', $folded) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function decisionCues(): array
    {
        $b = self::B;

        return [
            $b."(?:we|they|team|everyone|all)\s+(?:have\s+|had\s+)?(?:decided|agreed|resolved|settled)".self::E,
            '^(?:decision|decided|agreed|final decision|approved)\s*[:\-,]',
            $b."(?:it's|it is|that's|that is)\s+(?:decided|agreed|settled|approved)".self::E,
            $b."(?:let's|lets|we'll|we will|we are going to|we're going to)\s+(?:go with|use|stick with|pick|choose|adopt|keep|switch to|move to|ship|launch|postpone|delay)".self::E,
            $b.'(?:the plan is|we are going with|we are moving to)'.self::E,
            '(?:قررنا|اتفقنا|تم الاتفاق|تم اعتماد|تقرر|وافقنا|القرار|خلاصه القرار)',
            '(?:هنمشي ب|هنستخدم|هنختار|هنعتمد|هنكمل ب|هناجل|هنؤجل|هنوقف)',
        ];
    }

    /** @return list<string> */
    private function openCues(): array
    {
        $b = self::B;

        return [
            '^(?:open question|question|tbd|to be decided|unresolved)\s*[:\-]',
            $b.'(?:still\s+)?(?:need|have|needs)\s+to\s+(?:figure out|decide|determine|find out|work out|clarify)'.self::E,
            $b.'(?:we|i|nobody|no one|they)\s+(?:do not|don\'t|dont)\s+(?:know|have)\s+(?:yet\s+)?(?:whether|if|who|when|what|how|which|why)'.self::E,
            $b.'(?:not sure|unclear|undecided|unknown|not decided yet|still open|up in the air)'.self::E,
            '(?:لسه\s+(?:مش\s+)?(?:محدد|متفقين|عارفين|قررنا)|مش\s+(?:عارفين|متاكدين|محدد)|محتاجين\s+نعرف|لسه\s+مفتوح|سؤال\s+مفتوح|لسه\s+محتاج\s+نقرر)',
        ];
    }

    /** @return list<string> */
    private function requestCues(): array
    {
        return [
            self::B.'(?:can|could|would|will)\s+you'.self::E,
            self::B.'(?:ممكن|تقدر|تقدري|تقدروا|هتقدر|هتقدري)'.self::E,
        ];
    }

    /** @return list<string> */
    private function firstPersonCues(): array
    {
        $b = self::B;
        $stems = self::ARABIC_STEMS;

        return [
            $b."i(?:'ll|\s+will|\s+shall|'m going to|\s+am going to|'m gonna|\s+am gonna|\s+can take|\s+can do|\s+can handle|\s+need to|\s+have to|\s+should|\s+must)".self::E,
            $b.'let me'.self::E,
            $b."i'll".self::E,
            $b.'(?:انا\s+)?ها?(?:ا?(?:'.$stems.'))\p{L}*',
            $b.'(?:خليني|سيبها عليا|عليا)'.self::E,
            $b.'انا\s+هاخد|هاخد'.self::E,
        ];
    }

    /** @return list<string> */
    private function needCues(): array
    {
        $b = self::B;
        $stems = self::ARABIC_STEMS;

        return [
            $b."(?:we|someone|somebody|team|you|they|everyone)\s+(?:still\s+)?(?:need to|needs to|should|have to|must|ought to|will need to)".self::E,
            $b.'(?:need|needs) to'.self::E,
            $b.'(?:has|have) to'.self::E,
            $b.'must'.self::E,
            '^(?:todo|to-do|action(?: item)?|follow[- ]up|next step)\s*[:\-]',
            $b."let's\s+(?:make sure|schedule|set up|send|prepare|follow up|check|review|book|finalize|write|update|fix|ask|reach out|circle back|sync)".self::E,
            $b.'please\s+\p{L}+',
            $b.'(?:لازم|محتاجين|محتاج|المفروض|ضروري|يجب|لازمه)'.self::E,
            $b.'هن(?:ا?(?:'.$stems.'))\p{L}*',
        ];
    }

    /** @param array<string, string> $names */
    private function namedAssignee(string $folded, array $names): ?string
    {
        if ($names === []) {
            return null;
        }

        $aliases = array_keys($names);
        usort($aliases, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $name = '(?<n>'.implode('|', array_map(fn ($a) => preg_quote($a, '/'), $aliases)).')';
        $b = self::B;
        $e = self::E;
        $verbs = "(?:will|shall|should|needs? to|has to|have to|must|is going to|is gonna|'ll|can you|could you|would you|will you|please|can|could|is responsible|is taking|takes|owns|to take)";

        $patterns = [
            '/^(?:action(?: item)?|todo|to-do|task|owner)\s*(?:for)?\s*[:\-]\s*@?'.$name.$e.'/u',
            '/'.$b.'@?'.$name.$e.'[,:]?\s+'.$verbs.$e.'/u',
            '/'.$b.'(?:let\'s have|ask|assign(?:ed)? to|assigning|over to|owner is|owned by|handled by|taken by|led by)\s+@?'.$name.$e.'/u',
            '/'.$b.'@'.$name.$e.'/u',
            '/'.$b.$name.$e.'\s+ه[يت]\p{L}+/u',
            '/'.$b.'(?:يا|على|خلي|خلى|ممكن|تقدر|لازم|المفروض|محتاجين)\s+'.$name.$e.'/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $folded, $m) === 1) {
                return $names[$m['n']] ?? null;
            }
        }

        return null;
    }

    /**
     * @param  list<TranscriptLine>  $lines
     * @return ?array{line: TranscriptLine, class: ?array}
     */
    private function nextOtherSpeaker(array $lines, array $classified, int $i): ?array
    {
        $next = $lines[$i + 1] ?? null;
        if ($next === null || $next->speaker === null || $next->speaker === $lines[$i]->speaker) {
            return null;
        }

        return ['line' => $next, 'class' => $classified[$i + 1]];
    }

    private function answeredByDecision(array $lines, array $classified, int $i): bool
    {
        for ($j = $i + 1; $j <= $i + 2; $j++) {
            if (! isset($lines[$j])) {
                break;
            }
            $differentSpeaker = $lines[$j]->speaker !== null && $lines[$j]->speaker !== $lines[$i]->speaker;
            if ($differentSpeaker && ($classified[$j]['kind'] ?? null) === 'decision') {
                return true;
            }
        }

        return false;
    }
}
