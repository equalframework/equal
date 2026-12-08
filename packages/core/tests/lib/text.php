<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\text\TextTransformer;

$tests = [
    '1001' => [
        'description' => 'Transliterate accented letters and expand ligatures while preserving case.',
        'act'         => fn() => TextTransformer::toAscii('Été à Łódka – Straße, Æsir et œuvre, Þing'),
        'assert'      => fn($value) => $value === 'Ete a Lodka – Strasse, AEsir et oeuvre, Thing'
    ],
    '1002' => [
        'description' => 'Preserve ASCII text and Unicode characters outside the transliteration map.',
        'act'         => fn() => TextTransformer::toAscii('ABC-123 東京'),
        'assert'      => fn($value) => $value === 'ABC-123 東京'
    ],
    '2001' => [
        'description' => 'Normalize accents, case, and surrounding punctuation while preserving internal apostrophes and dashes.',
        'act'         => fn() => TextTransformer::normalize("._--L'Été+ BLEU-42!?--_. "),
        'assert'      => fn($value) => $value === "l'ete bleu-42"
    ],
    '2002' => [
        'description' => 'Return an empty string when the input contains only removable punctuation.',
        'act'         => fn() => TextTransformer::normalize(' ._!+?- '),
        'assert'      => fn($value) => $value === ''
    ],
    '3001' => [
        'description' => 'Build a lowercase slug with dash-separated words.',
        'act'         => fn() => TextTransformer::slugify('  Café du Marché 2026!  '),
        'assert'      => fn($value) => $value === 'cafe-du-marche-2026'
    ],
    '3002' => [
        'description' => 'Apply the requested slug limit after expanding ligatures.',
        'act'         => fn() => TextTransformer::slugify('Œuvre nouvelle', 6),
        'assert'      => fn($value) => $value === 'oeuvre'
    ],
    '3003' => [
        'description' => 'Limit slugs to 255 bytes by default.',
        'act'         => fn() => TextTransformer::slugify(str_repeat('É', 260)),
        'assert'      => fn($value) => $value === str_repeat('e', 255)
    ],
    '4001' => [
        'description' => 'Stop an excerpt before the first word that exceeds the limit.',
        'act'         => fn() => TextTransformer::excerpt('alpha beta gamma', 11),
        'assert'      => fn($value) => rtrim($value) === 'alpha beta' && strlen($value) <= 11
    ],
    '4002' => [
        'description' => 'Keep all words when the whole string fits within the excerpt limit.',
        'act'         => fn() => TextTransformer::excerpt('alpha beta', 20),
        'assert'      => fn($value) => rtrim($value) === 'alpha beta' && strlen($value) <= 20
    ],
    '4003' => [
        'description' => 'Truncate the first word when it alone exceeds the excerpt limit.',
        'act'         => fn() => TextTransformer::excerpt('alphabet soup', 4),
        'assert'      => fn($value) => $value === 'alph'
    ],
    '4004' => [
        'description' => 'Return an empty excerpt for a zero length limit.',
        'act'         => fn() => TextTransformer::excerpt('alpha beta', 0),
        'assert'      => fn($value) => $value === ''
    ],
    '5001' => [
        'description' => 'Apply specific French plural endings before the generic suffix rule.',
        'act'         => fn() => array_map([TextTransformer::class, 'axiomize'], [
            'chapeaux', 'chevaux', 'feux', 'bijoux', 'livres'
        ]),
        'assert'      => fn($values) => $values === ['chapeau', 'cheval', 'feu', 'bijou', 'livre']
    ],
    '5002' => [
        'description' => 'Apply French suffix rules for feminine words and derived forms.',
        'act'         => fn() => array_map([TextTransformer::class, 'axiomize'], [
            'bonne', 'regional', 'jardinage', 'chanteuse', 'actrice', 'premiere'
        ]),
        'assert'      => fn($values) => $values === ['bon', 'region', 'jardiner', 'chanteur', 'acteur', 'premier']
    ],
    '5003' => [
        'description' => 'Preserve words with no matching suffix and words equal to a whole suffix.',
        'act'         => fn() => array_map([TextTransformer::class, 'axiomize'], ['chat', 'aux', 's']),
        'assert'      => fn($values) => $values === ['chat', 'aux', 's']
    ],
    '6001' => [
        'description' => 'Filter French stop words and words shorter than three characters by default.',
        'act'         => fn() => array_map([TextTransformer::class, 'is_relevant'], ['les', 'du', 'chat']),
        'assert'      => fn($values) => $values === [false, false, true]
    ],
    '6002' => [
        'description' => 'Use the stop-word list for the requested language.',
        'act'         => fn() => [
            TextTransformer::is_relevant('the', 'en'),
            TextTransformer::is_relevant('the', 'fr'),
            TextTransformer::is_relevant('pour', 'fr'),
            TextTransformer::is_relevant('pour', 'en')
        ],
        'assert'      => fn($values) => $values === [false, true, false, true]
    ],
    '6003' => [
        'description' => 'Apply the minimum word length for languages without a stop-word list.',
        'act'         => fn() => [
            TextTransformer::is_relevant('zu', 'de'),
            TextTransformer::is_relevant('und', 'de')
        ],
        'assert'      => fn($values) => $values === [false, true]
    ]
];

// Hashing requires the optional GMP extension.
if(extension_loaded('gmp')) {
    $tests['7001'] = [
        'description' => 'Return the hash as an unsigned decimal string, including values above the signed 64-bit limit.',
        'act'         => fn() => [TextTransformer::hash('hello'), TextTransformer::hash('')],
        'assert'      => fn($hashes) => $hashes === ['6719722671305337462', '15284527576400310788']
    ];
}
