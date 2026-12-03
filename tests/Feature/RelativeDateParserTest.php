<?php

namespace Tests\Feature;

use App\Analysis\RelativeDateParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RelativeDateParserTest extends TestCase
{
    private function resolve(string $text, string $meeting = '2026-12-02', int $lastWorkday = 5): ?string
    {
        $parsed = (new RelativeDateParser($lastWorkday))->parse($text, CarbonImmutable::parse($meeting));

        return $parsed?->date->toDateString();
    }

    public function test_the_fixture_dates_have_the_weekdays_the_tests_assume(): void
    {
        $this->assertSame('Wednesday', CarbonImmutable::parse('2026-12-02')->englishDayOfWeek);
        $this->assertSame('Thursday', CarbonImmutable::parse('2026-12-03')->englishDayOfWeek);
        $this->assertSame('Friday', CarbonImmutable::parse('2026-12-04')->englishDayOfWeek);
        $this->assertSame('Saturday', CarbonImmutable::parse('2026-12-05')->englishDayOfWeek);
    }

    public static function english(): array
    {
        return [
            'by Friday from a Wednesday' => ['send it by Friday', '2026-12-02', '2026-12-04'],
            'weekday already passed this week rolls to next week' => ['finish by Tuesday', '2026-12-03', '2026-12-08'],
            'Monday said on a Friday' => ['ready by Monday', '2026-12-04', '2026-12-07'],
            'same weekday means a week later' => ['by Wednesday', '2026-12-02', '2026-12-09'],
            'this Friday' => ['done this Friday', '2026-12-02', '2026-12-04'],
            'next Friday is the Friday of next week' => ['next Friday works', '2026-12-02', '2026-12-11'],
            'next Monday' => ['next Monday', '2026-12-02', '2026-12-07'],
            'tomorrow' => ['I will do it tomorrow', '2026-12-02', '2026-12-03'],
            'today' => ['needs to happen today', '2026-12-02', '2026-12-02'],
            'end of day' => ['by end of day', '2026-12-02', '2026-12-02'],
            'day after tomorrow' => ['the day after tomorrow', '2026-12-02', '2026-12-04'],
            'end of next week' => ['by end of next week', '2026-12-02', '2026-12-11'],
            'end of the week' => ['by the end of the week', '2026-12-02', '2026-12-04'],
            'end of the week said on a Saturday is next week' => ['by end of the week', '2026-12-05', '2026-12-11'],
            'next week' => ['sometime next week', '2026-12-02', '2026-12-11'],
            'this week' => ['this week please', '2026-12-02', '2026-12-04'],
            'end of month' => ['by end of the month', '2026-12-02', '2026-12-31'],
            'in three days' => ['in three days', '2026-12-02', '2026-12-05'],
            'in 2 weeks' => ['in 2 weeks', '2026-12-02', '2026-12-16'],
            'in a week' => ['in a week', '2026-12-02', '2026-12-09'],
            'iso date' => ['due 2026-12-18', '2026-12-02', '2026-12-18'],
            'month and day' => ['by December 18', '2026-12-02', '2026-12-18'],
            'day and month' => ['by 5 January', '2026-12-02', '2027-01-05'],
            'month day already passed rolls to next year' => ['by Dec 1', '2026-12-02', '2027-12-01'],
            'across a month boundary' => ['by Friday', '2026-12-30', '2027-01-01'],
        ];
    }

    #[DataProvider('english')]
    public function test_english_phrases(string $text, string $meeting, string $expected): void
    {
        $this->assertSame($expected, $this->resolve($text, $meeting));
    }

    public static function arabic(): array
    {
        return [
            'بكرة' => ['هبعت التقرير بكرة', '2026-12-03'],
            'بكره spelling' => ['بكره الصبح', '2026-12-03'],
            'بعد بكرة' => ['بعد بكرة', '2026-12-04'],
            'النهارده' => ['لازم النهارده', '2026-12-02'],
            'الأسبوع الجاي' => ['الأسبوع الجاي', '2026-12-11'],
            'الاسبوع الجاي without hamza' => ['الاسبوع الجاي', '2026-12-11'],
            'نهاية الأسبوع' => ['قبل نهاية الأسبوع', '2026-12-04'],
            'آخر الأسبوع الجاي' => ['آخر الأسبوع الجاي', '2026-12-11'],
            'الخميس الجاي' => ['الخميس الجاي', '2026-12-03'],
            'يوم الخميس' => ['قبل يوم الخميس', '2026-12-03'],
            'يوم الأحد' => ['يوم الأحد', '2026-12-06'],
            'الاتنين الجاي' => ['الاتنين الجاي', '2026-12-07'],
            'بعد يومين' => ['بعد يومين', '2026-12-04'],
            'كمان أسبوع' => ['كمان أسبوع', '2026-12-09'],
            'Arabic-Indic digits' => ['بعد ٣ ايام', '2026-12-05'],
            'نهاية الشهر' => ['نهاية الشهر', '2026-12-31'],
        ];
    }

    #[DataProvider('arabic')]
    public function test_arabic_phrases(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->resolve($text));
    }

    public function test_the_phrase_is_returned_as_written(): void
    {
        $parsed = (new RelativeDateParser)->parse('I will send it by Friday if I can.', CarbonImmutable::parse('2026-12-02'));
        $this->assertSame('by Friday', $parsed->phrase);

        $ar = (new RelativeDateParser)->parse('هبعت التقرير الأسبوع الجاي إن شاء الله', CarbonImmutable::parse('2026-12-02'));
        $this->assertSame('الأسبوع الجاي', $ar->phrase);
    }

    public function test_text_without_a_date_gives_null(): void
    {
        $this->assertNull($this->resolve('We should talk about pricing'));
        $this->assertNull($this->resolve('I sat down and monitored the sundial'));
        $this->assertNull($this->resolve('لازم نراجع الميزانية'));
    }

    public function test_the_last_working_day_is_configurable(): void
    {
        $this->assertSame('2026-12-03', $this->resolve('by end of the week', '2026-12-02', 4));
        $this->assertSame('2026-12-10', $this->resolve('next week', '2026-12-02', 4));
    }

    public function test_an_impossible_calendar_date_is_not_resolved(): void
    {
        $this->assertNull($this->resolve('due 2026-02-30'));
        $this->assertNull($this->resolve('by 31 February'));
    }
}
