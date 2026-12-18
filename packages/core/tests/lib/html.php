<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\html\HTMLToText;
use equal\html\HtmlBlock;
use equal\html\HtmlInline;
use equal\html\HtmlTag;
use equal\html\HtmlTemplate;
use equal\html\HtmlWrapper;

$tests = [
    '1001' => [
        'description' => 'Convert accented text and HTML entities to UTF-8 plain text.',
        'act'         => fn() => trim(HTMLToText::convert('<p>Café <em>&quot;au lait&quot;</em> &amp; th&eacute;</p>', false)),
        'assert'      => fn($text) => $text === 'Café "au lait" & thé'
    ],
    '1002' => [
        'description' => 'Remove scripts, styles, and stylesheet links during text conversion.',
        'act'         => fn() => trim(HTMLToText::convert(
            '<script>fixture();</script><script>second();</script><style>p { color: red; }</style>'
            .'<link rel="stylesheet" href="fixture.css"><p>Visible text</p>',
            false
        )),
        'assert'      => fn($text) => $text === 'Visible text'
    ],
    '1003' => [
        'description' => 'Keep paragraph breaks while collapsing repeated whitespace in multiline text.',
        'act'         => fn() => trim(HTMLToText::convert("<p>First   line</p>\n\n\n<p>Second</p>")),
        'assert'      => fn($text) => $text === "First line\nSecond"
    ],
    '1004' => [
        'description' => 'Separate headings, list items, and table cells in single-line output.',
        'act'         => fn() => trim(HTMLToText::convert(
            "<h1>Title</h1>\n<ul><li>First</li><li>Second</li></ul>\n<table><tr><td>One</td><td>Two</td></tr></table>",
            false
        )),
        'assert'      => fn($text) => $text === 'Title First Second One Two'
    ],
    '2001' => [
        'description' => 'Render a placeholder with its callback using both template parameters and tag attributes.',
        'arrange'     => fn() => new HtmlTemplate(
            '<p><var id="name" prefix="Hello ">placeholder</var>!</p>',
            ['name' => fn($params, $attributes) => $attributes['prefix'].$params['name']],
            ['name' => 'Café']
        ),
        'act'         => fn($template) => $template->getHtml(),
        'assert'      => fn($html) => $html === '<p>Hello Café!</p>'
    ],
    '2002' => [
        'description' => 'Resolve direct parameters and nested dot paths in separate placeholders.',
        'arrange'     => fn() => new HtmlTemplate(
            '<h1><var id="title"></var></h1><p><var id="contact.profile.name"></var></p>',
            [],
            ['title' => 'Greeting', 'contact' => ['profile' => ['name' => 'Alice']]]
        ),
        'act'         => fn($template) => $template->getHtml(),
        'assert'      => fn($html) => $html === '<h1>Greeting</h1><p>Alice</p>'
    ],
    '2003' => [
        'description' => 'Keep inner HTML without an identifier and render missing parameters as empty strings.',
        'arrange'     => fn() => new HtmlTemplate(
            '<p><var> <strong>literal</strong> </var>|<var id="missing.path">fallback</var>|<var id="missing">fallback</var></p>',
            []
        ),
        'act'         => fn($template) => $template->getHtml(),
        'assert'      => fn($html) => $html === '<p><strong>literal</strong>||</p>'
    ],
    '2004' => [
        'description' => 'Use replacement templates, callbacks, and parameters when rendering again.',
        'act'         => function() {
            $template = new HtmlTemplate(' <p>Original</p> ', []);
            $original = $template->getHtml();
            $template->setTemplate('<b><var id="label"></var></b>');
            $template->setRenderer(['label' => fn($params) => strtoupper($params['label'])]);
            $template->setParams(['label' => 'updated']);

            return [$original, $template->getHtml()];
        },
        'assert'      => fn($result) => $result === ['<p>Original</p>', '<b>UPDATED</b>']
    ],
    '3001' => [
        'description' => 'Render a complete HTML document and append content to the default body.',
        'act'         => fn() => (string) (new HtmlWrapper())->add('<p>First</p>')->add('<p>Second</p>'),
        'assert'      => fn($html) => str_starts_with($html, "<!DOCTYPE html>\n<html>")
            && str_contains($html, '<meta charset="UTF-8" />')
            && str_contains($html, '<body><p>First</p><p>Second</p></body>')
            && str_ends_with(trim($html), '</html>')
    ],
    '3002' => [
        'description' => 'Render document metadata, external assets, and inline styles and scripts in the head.',
        'act'         => function() {
            $wrapper = new HtmlWrapper();
            $wrapper->setCharset('ISO-8859-1');
            $wrapper->addMeta('author', 'Example')->addCSSFile('fixture.css')->addJSFile('fixture.js')
                ->addStyle('p { color: blue; }')->addScript('const fixture = true;')->add('<p>Body</p>');

            return explode('</head>', (string) $wrapper, 2)[0];
        },
        'assert'      => fn($head) => str_contains($head, '<meta name="author" content="Example" />')
            && str_contains($head, '<meta charset="ISO-8859-1" />')
            && str_contains($head, '<link rel="stylesheet" href="fixture.css"')
            && str_contains($head, 'src="fixture.js"></script>')
            && str_contains($head, '<style type="text/css">p { color: blue; }</style>')
            && str_contains($head, '>const fixture = true;</script>')
    ],
    '3003' => [
        'description' => 'Use the supplied body tag and render its nested children in order.',
        'act'         => function() {
            $wrapper = new HtmlWrapper();
            $body = new HtmlBlock(null, 'body', null, ['class' => 'demo'], [new HtmlInline(null, 'strong', null, null, 'Hello')]);

            return (string) $wrapper->add($body)->add('Tail');
        },
        'assert'      => fn($html) => substr_count($html, '<body') === 1
            && str_contains($html, '<body class="demo"><strong>Hello</strong>Tail</body>')
    ],
    '3004' => [
        'description' => 'Combine tag attributes and styles and render a changed identifier.',
        'act'         => function() {
            $tag = new HtmlTag('original', 'section', ['color' => 'blue'], ['title' => 'Before'], ['Content']);
            $tag->setId('updated');
            $tag->setStyle(['color' => 'red', 'margin' => '0']);
            $tag->setAttributes(['title' => 'After', 'class' => 'example']);

            return $tag->getHTML();
        },
        'assert'      => fn($html) => $html === '<section id="updated" style="color: red;margin: 0;" title="After" class="example">Content</section>'
    ],
    '3005' => [
        'description' => 'Use default inline and block tags, accept string children, and reject invalid tag changes.',
        'act'         => function() {
            $inline = new HtmlInline(null);
            $block = new HtmlBlock(null);
            $inline->setTagName('div');
            $block->setTagName('span');

            return [$inline->add('Inline'), $inline->add(123), $block->add('Block'), $block->add(123), (string) $inline, (string) $block];
        },
        'assert'      => fn($result) => $result === [true, false, true, false, '<span>Inline</span>', '<div>Block</div>']
    ],
    '3006' => [
        'description' => 'Accept a body through the legacy setter and preserve it when invalid input is rejected.',
        'act'         => function() {
            $wrapper = new HtmlWrapper();
            $accepted = $wrapper->setBody('<body>Explicit body</body>');
            $rejected = $wrapper->setBody(['invalid']);

            return [$accepted, $rejected, (string) $wrapper];
        },
        'assert'      => fn($result) => $result[0] === true && $result[1] === false
            && str_contains($result[2], '<body>Explicit body</body>')
    ]
];
