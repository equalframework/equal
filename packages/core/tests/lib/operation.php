<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\orm\Operation;

$tests = [
    '1001' => [
        'description' => 'Operation evaluates each unary operator on a collection field.',
        'act' => function() {
            $items = [['amount' => 0], ['amount' => -2], ['amount' => 6]];
            $results = [];
            foreach(['ABS', 'AVG', 'COUNT', 'DIFF', 'MIN', 'MAX', 'SUM'] as $operator) {
                $results[$operator] = (new Operation($operator, 'object.amount'))->compute($items);
            }
            return $results;
        },
        'assert' => fn($results) => $results === [
            'ABS' => [0, 2, 6],
            'AVG' => 4 / 3,
            'COUNT' => 3,
            'DIFF' => -4,
            'MIN' => -2,
            'MAX' => 6,
            'SUM' => 4
        ]
    ],
    '1002' => [
        'description' => 'Operation applies each binary operator to scalar operands.',
        'act' => function() {
            $results = [];
            foreach(['+', '-', '*', '/', '%', '^'] as $operator) {
                $results[$operator] = (new Operation([$operator, 5, 2]))->compute([]);
            }
            return $results;
        },
        'assert' => fn($results) => $results === ['+' => 7, '-' => 3, '*' => 10, '/' => 2.5, '%' => 1, '^' => 25]
    ],
    '1003' => [
        'description' => 'Operation pairs two field operands by row and applies a scalar to every row.',
        'act' => function() {
            $items = [['amount' => 8, 'fee' => 2], ['amount' => 15, 'fee' => 3]];
            return [
                (new Operation(['/', 'object.amount', 'object.fee']))->compute($items),
                (new Operation(['-', 'object.amount', 2]))->compute($items)
            ];
        },
        'assert' => fn($results) => $results === [[4, 5], [6, 13]]
    ],
    '1004' => [
        'description' => 'Operation evaluates nested arithmetic and aggregation, including an average over an empty collection.',
        'act' => function() {
            $items = [['amount' => 3], ['amount' => 7]];
            return [
                (new Operation(['+', ['SUM', ['*', 'object.amount', 2]], ['COUNT', 'object.amount']]))->compute($items),
                (new Operation(['AVG', 'object.amount']))->compute([])
            ];
        },
        'assert' => fn($results) => $results === [22, 0]
    ]
];
