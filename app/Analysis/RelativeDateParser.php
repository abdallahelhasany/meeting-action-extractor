<?php

namespace App\Analysis;

use Carbon\CarbonImmutable;

/**
 * Resolves English and Arabic (Egyptian and Modern Standard) deadline phrases
 * against a meeting date. Pure logic, no framework or database dependency.
 *
 * Rules, in the order they are tried:
 *  - ISO dates (2026-12-18) and "18 December" / "December 18" (rolls to next year if already past)
 *  - day after tomorrow, tomorrow, today / tonight / end of day
 *  - "in 3 days", "in two weeks", "بعد يومين", "كمان اسبوع"
 *  - end of next week, end of (this) week, next week, this week: the last working day of that week
 *  - end of the month
 *  - "next Friday": that weekday in the week after the meeting's week (weeks start Monday)
 *  - "Friday", "by Friday", "this Friday", "الخميس الجاي": the first such weekday strictly after
 *    the meeting day, so a weekday that already passed this week means next week's
 */
final class RelativeDateParser
{
    private const B = '(?<![\p{L}\p{N}])';

    private const E = '(?![\p{L}\p{N}])';

    /** ISO weekday => alternatives (already folded: lower case, ا/ي/ه forms). */
    private const WEEKDAYS = [
        1 => 'monday|mon|الاثنين|الاتنين|الاثنين',
        2 => 'tuesday|tues|tue|الثلاثاء|التلات|الثلاث',
        3 => 'wednesday|weds|wed|الاربعاء|الاربعا',
        4 => 'thursday|thurs|thur|الخميس',
        5 => 'friday|fri|الجمعه',
        6 => 'saturday|السبت',
        7 => 'sunday|الاحد',
    ];

    /** Short English forms that are also common words and must not match on their own. */
    private const AMBIGUOUS = ['mon', 'tue', 'wed', 'fri', 'thur', 'weds'];

    private const MONTHS = [
        1 => 'january|jan', 2 => 'february|feb', 3 => 'march|mar', 4 => 'april|apr',
        5 => 'may', 6 => 'june|jun', 7 => 'july|jul', 8 => 'august|aug',
        9 => 'september|sept|sep', 10 => 'october|oct', 11 => 'november|nov', 12 => 'december|dec',
    ];

    private const NUMBER_WORDS = [
        'a' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5,
        'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
    ];

    public function __construct(private readonly int $lastWorkday = 5) {}

    public function parse(string $text, CarbonImmutable $meetingDate): ?ParsedDate
    {
        $original = TextNormalizer::stripMarks($text);
        $folded = TextNormalizer::fold($original);
        $meeting = $meetingDate->startOfDay();

        foreach ($this->rules($meeting) as [$pattern, $resolver]) {
            if (! preg_match('/'.self::B.'(?:'.$pattern.')'.self::E.'/u', $folded, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $date = $resolver(array_map(fn ($g) => $g[0], $m));
            if ($date === null) {
                continue;
            }

            $start = mb_strlen(substr($folded, 0, $m[0][1]));
            $phrase = mb_substr($original, $start, mb_strlen($m[0][0]));

            return new ParsedDate($date, trim($phrase));
        }

        return null;
    }

    /**
     * @return list<array{0: string, 1: callable(array<int|string, string>): ?CarbonImmutable}>
     */
    private function rules(CarbonImmutable $meeting): array
    {
        $months = [];
        foreach (self::MONTHS as $number => $names) {
            $months[$number] = $names;
        }
        $monthAlt = implode('|', $months);
        $weekdayAlt = $this->weekdayAlternatives();
        $nextWeekAr = '(?:الجاي|الجايه|القادم|اللي جاي|الجاى)';

        return [
            ['(?<y>\d{4})-(?<mo>\d{2})-(?<d>\d{2})', function ($m) {
                return checkdate((int) $m['mo'], (int) $m['d'], (int) $m['y'])
                    ? CarbonImmutable::create((int) $m['y'], (int) $m['mo'], (int) $m['d'])->startOfDay()
                    : null;
            }],
            ['(?<d>\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?(?<mn>'.$monthAlt.')|(?<mn2>'.$monthAlt.')\s+(?<d2>\d{1,2})(?:st|nd|rd|th)?',
                function ($m) use ($meeting) {
                    $name = ($m['mn'] ?? '') !== '' ? $m['mn'] : ($m['mn2'] ?? '');
                    $day = (int) (($m['d'] ?? '') !== '' ? $m['d'] : ($m['d2'] ?? 0));

                    return $this->monthDay($name, $day, $meeting);
                }],
            ['day after tomorrow|بعد بكره|بعد بكرا|بعد غدا|بعد غد', fn () => $meeting->addDays(2)],
            ['tomorrow|tmrw|بكره|بكرا|غدا|غدًا', fn () => $meeting->addDay()],
            ['today|tonight|end of (?:the )?day|eod|النهارده|اليوم|الليله', fn () => $meeting],
            ['(?:in|within)\s+(?<n>\d+|a|one|two|three|four|five|six|seven|eight|nine|ten)\s+(?<u>days?|weeks?)',
                function ($m) use ($meeting) {
                    $n = ctype_digit($m['n']) ? (int) $m['n'] : self::NUMBER_WORDS[$m['n']];

                    return str_starts_with($m['u'], 'week') ? $meeting->addWeeks($n) : $meeting->addDays($n);
                }],
            ['(?:بعد|كمان|خلال)\s+(?:(?<n>\d+)\s+)?(?<u>يومين|ايام|يوم|اسبوعين|اسابيع|اسبوع)',
                function ($m) use ($meeting) {
                    $n = ($m['n'] ?? '') !== '' ? (int) $m['n'] : 1;

                    return match ($m['u']) {
                        'يومين' => $meeting->addDays(2),
                        'اسبوعين' => $meeting->addWeeks(2),
                        'اسبوع', 'اسابيع' => $meeting->addWeeks($n),
                        default => $meeting->addDays($n),
                    };
                }],
            ['(?:by )?(?:the )?end of next week|(?:نهايه|اخر)\s+الاسبوع\s+'.$nextWeekAr, fn () => $this->workdayOfWeek($meeting->addWeek())],
            ['(?:by )?(?:the )?end of (?:the |this )?week|eow|(?:نهايه|اخر)\s+الاسبوع(?:\s+(?:ده|دا|هذا))?', function () use ($meeting) {
                $due = $this->workdayOfWeek($meeting);

                return $due->lessThan($meeting) ? $this->workdayOfWeek($meeting->addWeek()) : $due;
            }],
            ['next week|الاسبوع\s+'.$nextWeekAr, fn () => $this->workdayOfWeek($meeting->addWeek())],
            ['this week|الاسبوع\s+(?:ده|دا)|هذا الاسبوع', function () use ($meeting) {
                $due = $this->workdayOfWeek($meeting);

                return $due->lessThan($meeting) ? $this->workdayOfWeek($meeting->addWeek()) : $due;
            }],
            ['(?:by )?(?:the )?end of (?:the |this )?month|(?:نهايه|اخر)\s+الشهر', fn () => $meeting->endOfMonth()->startOfDay()],
            ['next\s+(?<wd>'.$weekdayAlt.')', fn ($m) => $this->weekdayNextWeek($meeting, $this->isoWeekday($m['wd']))],
            ['(?:يوم\s+)?(?<wd>'.$weekdayAlt.')\s+'.$nextWeekAr, fn ($m) => $this->weekdayUpcoming($meeting, $this->isoWeekday($m['wd']))],
            ['(?:(?:by|on|before|until|till|this|coming)\s+)?(?<wd>'.$weekdayAlt.')|(?:يوم\s+)?(?<wd2>الاثنين|الاتنين|الثلاثاء|التلات|الاربعاء|الاربعا|الخميس|الجمعه|السبت|الاحد)',
                function ($m) use ($meeting) {
                    $name = ($m['wd'] ?? '') !== '' ? $m['wd'] : ($m['wd2'] ?? '');

                    return $this->weekdayUpcoming($meeting, $this->isoWeekday($name));
                }],
        ];
    }

    private function weekdayAlternatives(): string
    {
        $all = [];
        foreach (self::WEEKDAYS as $names) {
            foreach (explode('|', $names) as $name) {
                if (! in_array($name, self::AMBIGUOUS, true)) {
                    $all[$name] = true;
                }
            }
        }
        $names = array_keys($all);
        usort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return implode('|', $names);
    }

    private function isoWeekday(string $name): int
    {
        foreach (self::WEEKDAYS as $iso => $names) {
            if (in_array($name, explode('|', $names), true)) {
                return $iso;
            }
        }

        throw new \LogicException("Unknown weekday {$name}");
    }

    private function workdayOfWeek(CarbonImmutable $inWeek): CarbonImmutable
    {
        return $inWeek->startOfWeek(CarbonImmutable::MONDAY)->addDays($this->lastWorkday - 1)->startOfDay();
    }

    private function weekdayNextWeek(CarbonImmutable $meeting, int $iso): CarbonImmutable
    {
        return $meeting->addWeek()->startOfWeek(CarbonImmutable::MONDAY)->addDays($iso - 1)->startOfDay();
    }

    private function weekdayUpcoming(CarbonImmutable $meeting, int $iso): CarbonImmutable
    {
        $ahead = ($iso - $meeting->dayOfWeekIso + 7) % 7;

        return $meeting->addDays($ahead === 0 ? 7 : $ahead);
    }

    private function monthDay(string $name, int $day, CarbonImmutable $meeting): ?CarbonImmutable
    {
        $month = null;
        foreach (self::MONTHS as $number => $names) {
            if (in_array($name, explode('|', $names), true)) {
                $month = $number;
            }
        }
        if ($month === null || $day < 1) {
            return null;
        }

        foreach ([$meeting->year, $meeting->year + 1] as $year) {
            if (! checkdate($month, $day, $year)) {
                continue;
            }
            $date = CarbonImmutable::create($year, $month, $day)->startOfDay();
            if ($date->greaterThanOrEqualTo($meeting)) {
                return $date;
            }
        }

        return null;
    }
}
