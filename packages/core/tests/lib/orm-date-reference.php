<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\DateReference;

$check_dates = static function(array $cases): array {
    $failures = [];
    foreach($cases as $descriptor => $expected_date) {
        $before = new DateTimeImmutable('today');
        $timestamp = (new DateReference($descriptor))->getDate();
        $after = new DateTimeImmutable('today');
        $actual = date('Y-m-d', $timestamp);
        $expected = [$expected_date($before)->format('Y-m-d'), $expected_date($after)->format('Y-m-d')];
        if(!in_array($actual, $expected, true)) {
            $failures[$descriptor] = ['actual' => $actual, 'expected' => array_values(array_unique($expected))];
        }
    }
    return $failures;
};

$quarter_start = static fn(DateTimeImmutable $day) => $day
    ->modify('first day of January')
    ->modify('+'.(3 * intdiv((int) $day->format('n') - 1, 3)).' months');
$semester_start = static fn(DateTimeImmutable $day) => $day
    ->modify((int) $day->format('n') <= 6 ? 'first day of January' : 'first day of July');
$sunday_of = static fn(DateTimeImmutable $day) => $day->modify('-'.$day->format('w').' days');

$tests = [
    '1001' => [
        'description' => 'DateReference accepts numeric timestamps and preserves its last value for an unrecognized descriptor.',
        'act' => static function() {
            $reference = new DateReference(1704067200);
            $initial_date = $reference->getDate();
            $reference->parse(0);
            $reference->parse('not a date descriptor');
            return [$initial_date, $reference->getDate()];
        },
        'assert' => static fn($result) => $result === [1704067200, 0]
    ],
    '1002' => [
        'description' => 'DateReference applies explicit and default offsets in all six interval units.',
        'act' => static fn() => $check_dates([
            'DATE.THIS(0).DAY' => static fn($day) => $day,
            'date.prev(2).day' => static fn($day) => $day->modify('-2 days'),
            'date.next.week' => static fn($day) => $day->modify('+1 week'),
            'date.next(2).month' => static fn($day) => $day->modify('+2 months'),
            'date.prev.quarter' => static fn($day) => $day->modify('-3 months'),
            'date.next.semester' => static fn($day) => $day->modify('+6 months'),
            'date.prev(2).year' => static fn($day) => $day->modify('-2 years')
        ]),
        'assert' => static fn($failures) => $failures === []
    ],
    '1003' => [
        'description' => 'DateReference returns the first and last dates of each calendar period.',
        'act' => static fn() => $check_dates([
            'date.this(0).week.first' => static fn($day) => $day->modify('Monday this week'),
            'date.this(0).week.last' => static fn($day) => $day->modify('Sunday this week'),
            'date.this(0).month.first' => static fn($day) => $day->modify('first day of this month'),
            'date.this(0).month.last' => static fn($day) => $day->modify('last day of this month'),
            'date.this(0).quarter.first' => $quarter_start,
            'date.this(0).quarter.last' => static fn($day) => $quarter_start($day)->modify('+3 months -1 day'),
            'date.this(0).semester.first' => $semester_start,
            'date.this(0).semester.last' => static fn($day) => $semester_start($day)->modify('+6 months -1 day'),
            'date.this(0).year.first' => static fn($day) => $day->modify('first day of January'),
            'date.this(0).year.last' => static fn($day) => $day->modify('last day of December')
        ]),
        'assert' => static fn($failures) => $failures === []
    ],
    '1004' => [
        'description' => 'DateReference selects numbered and last days within a period.',
        'act' => static fn() => $check_dates([
            'date.this(0).week.get(day:1)' => $sunday_of,
            'date.this(0).week.get(day:last)' => static fn($day) => $sunday_of($day)->modify('+6 days'),
            'date.this(0).month.get(day:10)' => static fn($day) => $day->modify('first day of this month')->modify('+9 days'),
            'date.this(0).quarter.get(day:last)' => static fn($day) => $quarter_start($day)->modify('+3 months -1 day'),
            'date.this(0).semester.get(day:2)' => static fn($day) => $semester_start($day)->modify('+1 day'),
            'date.this(0).year.get(day:last)' => static fn($day) => $day->modify('last day of December')
        ]),
        'assert' => static fn($failures) => $failures === []
    ],
    '1005' => [
        'description' => 'DateReference selects the Sunday starting a numbered or last week.',
        'act' => static fn() => $check_dates([
            'date.this(0).year.get(week:2)' => static fn($day) => $sunday_of($day->modify('January 8')),
            'date.this(0).month.get(week:last)' => static fn($day) => $sunday_of($day->modify('last day of this month'))
        ]),
        'assert' => static fn($failures) => $failures === []
    ],
    '1006' => [
        'description' => 'DateReference selects first, numbered, and last occurrences of named weekdays.',
        'act' => static fn() => $check_dates([
            'date.this(0).month.get(monday:first)' => static fn($day) => $day->modify('first Monday of this month'),
            'date.this(0).month.get(monday:2)' => static fn($day) => $day->modify('second Monday of this month'),
            'date.this(0).month.get(friday:last)' => static fn($day) => $day->modify('last Friday of this month')
        ]),
        'assert' => static fn($failures) => $failures === []
    ],
    '1007' => [
        'description' => 'DateReference keeps the period start for an unavailable weekday and the offset date for a malformed selector.',
        'act' => static fn() => $check_dates([
            'date.this(0).month.get(monday:99)' => static fn($day) => $day->modify('first day of this month'),
            'date.next.month.get(monday)' => static fn($day) => $day->modify('+1 month')
        ]),
        'assert' => static fn($failures) => $failures === []
    ]
];
