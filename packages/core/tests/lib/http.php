<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\http\HttpHeaders;
use equal\http\HttpHeadersHelper;
use equal\http\HttpRequest;
use equal\http\HttpResponse;
use equal\http\HttpUri;
use equal\http\HttpUriHelper;

$captureHttpResponse = function(HttpResponse $response): string {
    $headers_sent = headers_sent();
    $headers = headers_list();
    $status = http_response_code();
    $previous_handler = set_error_handler(
        function($severity, $message, $file, $line) use($headers_sent, &$previous_handler) {
            // PHPUnit may already have printed to stdout. Only the response body is captured here.
            if($headers_sent && str_contains($message, 'headers already sent')) {
                return true;
            }
            return $previous_handler ? $previous_handler($severity, $message, $file, $line) : false;
        },
        E_WARNING
    );

    ob_start();
    try {
        $response->send();
        return ob_get_contents();
    }
    finally {
        ob_end_clean();
        restore_error_handler();
        if(!$headers_sent) {
            header_remove();
            foreach($headers as $header) {
                header($header, false);
            }
            http_response_code($status ?: 200);
        }
    }
};

$tests = [
    '1001' => [
        'description' => 'Parse and reconstruct a URI with user information, a custom port, query, and fragment.',
        'arrange'     => fn() => new HttpUri('https://reader:example@example.test:9443/docs/page?lang=fr#section'),
        'act'         => fn($uri) => [
            $uri->scheme(), $uri->host(), $uri->getPort(), $uri->getUser(), $uri->getPassword(),
            $uri->getAuthority(), $uri->getBasePath(), $uri->query(), $uri->getFragment(), (string) $uri
        ],
        'assert'      => fn($parts) => $parts === [
            'https', 'example.test', 9443, 'reader', 'example',
            'reader:example@example.test:9443', '/docs', 'lang=fr', 'section',
            'https://reader:example@example.test:9443/docs/page?lang=fr#section'
        ]
    ],
    '1002' => [
        'description' => 'Apply URI setters and omit the default port when reconstructing the address.',
        'act'         => function() {
            $uri = (new HttpUri())->scheme('HTTPS')->host('EXAMPLE.TEST')->setPort(443)
                ->setPath('/docs')->query('lang=fr')->setFragment('page')->setUser('reader')->setPassword('example');

            return [$uri->getPort(), (string) $uri];
        },
        'assert'      => fn($parts) => $parts === [443, 'https://reader:example@example.test/docs?lang=fr#page']
    ],
    '1003' => [
        'description' => 'Read and update query parameters individually and in bulk.',
        'arrange'     => fn() => new HttpUri('https://example.test/items?q=A%26B&ids%5B%5D=12&ids%5B%5D=34'),
        'act'         => function($uri) {
            $before = $uri->get(['q', 'ids', 'missing']);
            $uri->set('q', 'new value')->set(['page' => 2, 'ids' => null]);

            return [$before, $uri->getParams(), $uri->get('ids', 'default')];
        },
        'assert'      => fn($result) => $result === [
            ['q' => 'A&B', 'ids' => ['12', '34'], 'missing' => null],
            ['q' => 'new value', 'page' => '2'],
            'default'
        ]
    ],
    '1004' => [
        'description' => 'Accept an internationalized hostname and reject an invalid URI.',
        'act'         => fn() => [
            HttpUri::isValid('https://münich.test/docs') !== false,
            (new HttpUri('https://münich.test/docs'))->getHost(),
            HttpUri::isValid('not-a-url')
        ],
        'assert'      => fn($result) => $result === [true, 'münich.test', false]
    ],
    '1005' => [
        'description' => 'Read each supplied URI independently through the static helper.',
        'act'         => fn() => [
            HttpUriHelper::getHost('https://example.test/docs'),
            HttpUriHelper::getPath('http://other.test/items'),
            HttpUriHelper::getPort('http://other.test/items')
        ],
        'assert'      => fn($parts) => $parts === ['example.test', '/items', 80]
    ],
    '2001' => [
        'description' => 'Normalize known header names and preserve custom header spelling.',
        'arrange'     => fn() => new HttpHeaders(['content-type' => 'text/plain', 'etag' => 'abc', 'X-FixtureID' => '42']),
        'act'         => fn($headers) => [
            $headers->toArray(), $headers->get('CONTENT-TYPE'), $headers->get('ETAG'), $headers->get('Missing', 'default')
        ],
        'assert'      => fn($result) => $result === [
            ['Content-Type' => 'text/plain', 'ETag' => 'abc', 'X-FixtureID' => '42'], 'text/plain', 'abc', 'default'
        ]
    ],
    '2002' => [
        'description' => 'Read the declared media type and charset separately from accepted formats.',
        'arrange'     => fn() => new HttpHeaders([
            'Content-Type' => 'application/json; charset=UTF-8', 'Accept' => 'text/plain;q=0.5, application/json'
        ]),
        'act'         => fn($headers) => [$headers->getContentType(), $headers->getCharset(), $headers->getAccept()],
        'assert'      => fn($result) => $result === ['application/json', 'UTF-8', ['text/plain', 'application/json']]
    ],
    '2003' => [
        'description' => 'Use accepted media types as the fallback when a content type is absent.',
        'act'         => function() {
            $headers = (new HttpHeaders())->setAccept(['text/plain', 'application/json']);

            return [$headers->get('Accept'), $headers->getContentType(), (new HttpHeaders())->getAccept()];
        },
        'assert'      => fn($result) => $result === ['text/plain, application/json', ['text/plain', 'application/json'], []]
    ],
    '2004' => [
        'description' => 'Read accepted charsets and update the existing Accept-Charset header.',
        'act'         => function() {
            $headers = new HttpHeaders(['Accept-Charset' => 'UTF-8, ISO-8859-1;q=0.8', 'Content-Type' => 'text/plain']);
            $before = $headers->getCharsets();
            $headers->setCharset('ASCII');

            return [$before, $headers->getCharset(), $headers->get('Content-Type')];
        },
        'assert'      => fn($result) => $result === [['UTF-8', 'ISO-8859-1'], 'ASCII', 'text/plain']
    ],
    '2005' => [
        'description' => 'Set a charset on text media and preserve it when changing the media type.',
        'act'         => function() {
            $text = (new HttpHeaders(['Content-Type' => 'text/plain']))->setCharset('utf-8')->setContentType('application/json');
            $binary = (new HttpHeaders(['Content-Type' => 'image/png']))->setCharset('utf-8');

            return [$text->get('Content-Type'), $binary->get('Content-Type')];
        },
        'assert'      => fn($types) => $types === ['application/json; charset=UTF-8', 'image/png']
    ],
    '2006' => [
        'description' => 'Read cookie values, skip malformed entries, and retain options for newly set cookies.',
        'act'         => function() {
            $headers = new HttpHeaders(['Cookie' => ' theme=dark ; malformed; locale=fr']);
            $headers->setCookie('locale', 'en', ['path' => '/docs', 'httponly' => true]);

            return [
                $headers->getCookies(), $headers->getCookie('missing', 'default'),
                $headers->getCookieParams('locale'), $headers->getCookieParams('theme')
            ];
        },
        'assert'      => fn($result) => $result === [
            ['theme' => 'dark', 'locale' => 'en'], 'default', ['path' => '/docs', 'httponly' => true], null
        ]
    ],
    '2007' => [
        'description' => 'Use forwarded address metadata and fall back to loopback when no valid address is present.',
        'act'         => fn() => [
            (new HttpHeaders(['X-Forwarded-For' => '192.0.2.10:8080, unknown']))->getIpAddress(),
            (new HttpHeaders(['X-Forwarded-For' => 'unknown']))->getIpAddress(),
            HttpHeadersHelper::getIpAddress()
        ],
        'assert'      => fn($addresses) => $addresses === ['192.0.2.10', '127.0.0.1', '127.0.0.1']
    ],
    '2008' => [
        'description' => 'Read languages from Accept-Language, then Content-Language, and default to English.',
        'act'         => fn() => [
            HttpHeadersHelper::getLanguages(['Accept-Language' => 'fr-BE,en;q=0.8', 'Content-Language' => 'de']),
            HttpHeadersHelper::getLanguage(['Content-Language' => 'nl-BE, fr']),
            HttpHeadersHelper::getLanguage()
        ],
        'assert'      => fn($result) => $result === [['fr-BE', 'en'], 'nl-BE', 'en']
    ],
    '2009' => [
        'description' => 'Read content type and charset metadata through the static header helpers.',
        'act'         => fn() => [
            HttpHeadersHelper::getContentType(['Content-Type' => 'text/xml; charset=UTF-8']),
            HttpHeadersHelper::getCharset(['Content-Type' => 'text/plain; charset=ISO-8859-1']),
            HttpHeadersHelper::getCharsets(['Accept-Charset' => 'ASCII, UTF-8']),
            HttpHeadersHelper::getCharset([])
        ],
        'assert'      => fn($result) => $result === ['text/xml', 'ISO-8859-1', ['ASCII', 'UTF-8'], '']
    ],
    '3001' => [
        'description' => 'Build the absolute request URI from Host and merge URI parameters into form data.',
        'arrange'     => fn() => new HttpRequest(
            'POST /submit?mode=uri HTTP/1.0',
            ['Host' => 'example.test:443', 'Content-Type' => 'application/x-www-form-urlencoded'],
            'mode=body&item%5B%5D=one'
        ),
        'act'         => fn($request) => [
            $request->method(), $request->getProtocolVersion(), $request->getUri(true), $request->header('Host'),
            $request->body(), $request->getBody(true)
        ],
        'assert'      => fn($result) => $result === [
            'POST', 1.0, 'https://example.test/submit?mode=uri', 'example.test',
            ['mode' => 'uri', 'item' => ['one']], 'mode=body&item%5B%5D=one'
        ]
    ],
    '3002' => [
        'description' => 'Include a nonstandard port in the Host header for an absolute request URI.',
        'act'         => fn() => (new HttpRequest('https://example.test:9443/items'))->getHeader('Host'),
        'assert'      => fn($host) => $host === 'example.test:9443'
    ],
    '3003' => [
        'description' => 'Reject a malformed request URI.',
        'act'         => function() {
            try {
                new HttpRequest('GET not-a-url HTTP/1.1');
            }
            catch(Exception $exception) {
                return [$exception->getMessage(), $exception->getCode()];
            }
            return null;
        },
        'assert'      => fn($error) => $error === ['invalid_uri', EQ_ERROR_UNKNOWN]
    ],
    '3004' => [
        'description' => 'Decode structured JSON media types and preserve large integers as strings.',
        'arrange'     => fn() => new HttpRequest(
            'https://example.test/items',
            ['Content-Type' => 'application/vnd.api+json'],
            '{"id":18446744073709551615,"enabled":false,"label":null}'
        ),
        'act'         => fn($request) => [$request->getBody(), $request->get(['label', 'missing']), $request->get('label', 'default')],
        'assert'      => fn($result) => $result === [
            ['id' => '18446744073709551615', 'enabled' => false, 'label' => null], ['label' => null, 'missing' => null], null
        ]
    ],
    '3005' => [
        'description' => 'Preserve malformed JSON and support assigning a valid JSON string as raw content.',
        'act'         => function() {
            $request = new HttpRequest('https://example.test/items', ['Content-Type' => 'application/json'], '{"broken":');
            $before = $request->body();
            $request->body('{"valid":true}', true);

            return [$before, $request->body(), $request->getBody(true)];
        },
        'assert'      => fn($result) => $result === ['{"broken":', '{"valid":true}', '{"valid":true}']
    ],
    '3006' => [
        'description' => 'Decode text fields and file content from a multipart body with a quoted boundary.',
        'arrange'     => fn() => "--fixture\r\nContent-Disposition: form-data; name=\"title\"\r\n\r\nCafé\r\n"
            ."--fixture\r\nContent-Disposition: form-data; name=\"upload\"; filename=\"file.txt\"\r\n"
            ."Content-Type: application/octet-stream\r\n\r\ncontents\r\n--fixture--\r\n",
        'act'         => fn($body) => (new HttpRequest(
            'https://example.test/items', ['Content-Type' => 'multipart/form-data; boundary="fixture"'], $body
        ))->getBody(),
        'assert'      => fn($result) => $result === ['title' => 'Café', 'upload' => "contents\r\n"]
    ],
    '3007' => [
        'description' => 'Keep a multipart body raw when its content type has no boundary.',
        'act'         => fn() => (new HttpRequest(
            'https://example.test/items', ['Content-Type' => 'multipart/form-data'], 'raw body'
        ))->getBody(),
        'assert'      => fn($body) => $body === 'raw body'
    ],
    '3008' => [
        'description' => 'Decode namespaced XML attributes, CDATA, and repeated elements.',
        'act'         => function() {
            $previous = libxml_use_internal_errors();
            try {
                $xml = '<x:root xmlns:x="urn:fixture" x:code="x"><x:name><![CDATA[Café]]></x:name>'
                    .'<x:row>one</x:row><x:row>two</x:row></x:root>';

                return (new HttpRequest(
                    'https://example.test/items', ['Content-Type' => 'application/example+xml'], $xml
                ))->getBody();
            }
            finally {
                libxml_use_internal_errors($previous);
            }
        },
        'assert'      => fn($body) => ($body['name'] ?? null) === 'root'
            && ($body['attributes'] ?? null) === ['x:code' => 'x']
            && ($body['children']['x:name']['value'] ?? null) === 'Café'
            && ($body['children'][0]['value'] ?? null) === 'one'
            && ($body['children'][1]['value'] ?? null) === 'two'
    ],
    '3009' => [
        'description' => 'Set, extend, read, and delete body parameters without changing the original raw payload.',
        'act'         => function() {
            $request = new HttpRequest('https://example.test/items', ['Content-Type' => 'text/plain'], 'raw body');
            $request->set('keep', 1)->set(['drop' => 2, 'other' => 3])->extendBody(['extra' => 4]);
            $request->del('drop')->del(['other', 'missing']);

            return [$request->getBody(), $request->getBody(true), $request->get('drop', 'default')];
        },
        'assert'      => fn($result) => $result === [['keep' => 1, 'extra' => 4], 'raw body', 'default']
    ],
    '3010' => [
        'description' => 'Clone a request without sharing mutable URI and header objects.',
        'act'         => function() {
            $original = new HttpRequest('https://example.test/items', ['X-Requested-With' => 'XMLHttpRequest']);
            $copy = clone $original;
            $copy->header('Host', 'mirror.test')->header('X-Requested-With', 'other');
            $copy->uri()->setPath('/copy');

            return [$original->getUri(true), $original->isXHR(), $copy->getUri(true), $copy->isXHR()];
        },
        'assert'      => fn($result) => $result === ['https://example.test/items', true, 'https://mirror.test/copy', false]
    ],
    '3011' => [
        'description' => 'Reject XML entity declarations and restore the previous libxml error handling setting.',
        'act'         => function() {
            $xml = '<!DOCTYPE root [<!ENTITY external SYSTEM "https://example.test/entity">]><root>&external;</root>';
            $previous = libxml_use_internal_errors(false);
            try {
                $body = (new HttpRequest(
                    'https://example.test/items', ['Content-Type' => 'application/xml'], $xml
                ))->getBody();

                return [$body, libxml_use_internal_errors()];
            }
            finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        },
        'assert'      => fn($result) => $result === [
            '<!DOCTYPE root [<!ENTITY external SYSTEM "https://example.test/entity">]><root>&external;</root>',
            false
        ]
    ],
    '4001' => [
        'description' => 'Parse a response status line and resolve the reason phrase when given a numeric status.',
        'act'         => function() {
            $response = new HttpResponse('HTTP/1.0 202 Accepted');
            $before = [$response->protocol(), $response->status(), $response->statusCode()];
            $response->statusCode(404)->protocol('HTTP/1.1');

            return [$before, $response->protocol(), $response->status(), $response->statusCode(), (new HttpResponse(204))->status()];
        },
        'assert'      => fn($result) => $result === [
            ['HTTP/1.0', '202 Accepted', 202], 'HTTP/1.1', '404 Not Found', 404, '204 No Content'
        ]
    ],
    '4002' => [
        'description' => 'Serialize JSON without escaping UTF-8 text or slashes.',
        'act'         => fn() => $captureHttpResponse(
            (new HttpResponse(200, [], ['label' => 'Café', 'path' => '/items']))->contentType('application/json')->charset('utf-8')
        ),
        'assert'      => fn($body) => json_decode($body, true, 512, JSON_THROW_ON_ERROR) === ['label' => 'Café', 'path' => '/items']
            && str_contains($body, 'Café') && str_contains($body, '/items')
    ],
    '4003' => [
        'description' => 'Report invalid JSON input when serializing invalid UTF-8.',
        'act'         => function() use($captureHttpResponse) {
            try {
                $captureHttpResponse(new HttpResponse(200, ['Content-Type' => 'application/json'], ['label' => "\xFF"]));
            }
            catch(Exception $exception) {
                return [$exception->getMessage(), $exception->getCode()];
            }
            return null;
        },
        'assert'      => fn($error) => $error === ['invalid_json_input', EQ_ERROR_UNKNOWN]
    ],
    '4004' => [
        'description' => 'Serialize nested XML response values and number list entries.',
        'act'         => fn() => $captureHttpResponse(new HttpResponse(
            200, ['Content-Type' => 'application/xml'], ['items' => [['name' => 'first'], ['name' => 'second']], 'total' => '2']
        )),
        'assert'      => function($body) {
            $xml = simplexml_load_string($body);
            return $xml !== false && (string) $xml->total === '2'
                && (string) $xml->items->elem[0]['id'] === '0' && (string) $xml->items->elem[0]->name === 'first'
                && (string) $xml->items->elem[1]['id'] === '1' && (string) $xml->items->elem[1]->name === 'second';
        }
    ],
    '4005' => [
        'description' => 'Prefix a UTF-8 CSV response with a BOM and preserve CSV without a charset.',
        'act'         => fn() => [
            $captureHttpResponse(new HttpResponse(200, ['Content-Type' => 'text/csv; charset=UTF-8'], "name,count\nCafé,2\n")),
            $captureHttpResponse(new HttpResponse(200, ['Content-Type' => 'text/csv'], "name,count\nCafe,2\n"))
        ],
        'assert'      => fn($bodies) => $bodies === ["\xEF\xBB\xBFname,count\nCafé,2\n", "name,count\nCafe,2\n"]
    ],
    '4006' => [
        'description' => 'Encode an array response as form data when no specific serializer is selected.',
        'act'         => fn() => $captureHttpResponse(new HttpResponse(
            200, ['Content-Type' => 'application/x-www-form-urlencoded'], ['label' => 'A & B', 'ids' => [3, 5]]
        )),
        'assert'      => function($body) {
            parse_str($body, $params);
            return $params === ['label' => 'A & B', 'ids' => ['3', '5']];
        }
    ]
];
