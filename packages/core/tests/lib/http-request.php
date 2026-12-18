<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\http\HttpRequest;

$tests = [
    '1001' => [
        'description' => 'A relative HTTP request uses the host header and the default HTTP port.',
        'act' => static function() {
            $request = new HttpRequest('GET /items?limit=2 HTTP/1.1', ['Host' => 'example.test']);
            return [$request->getUri(true), $request->body()];
        },
        'assert' => static fn($result) => $result === ['http://example.test/items?limit=2', ['limit' => '2']]
    ],
    '1002' => [
        'description' => 'HTTP requests send query parameters, JSON and form data and expose the final response after a redirect.',
        'act' => static function() {
            $script = <<<'PHP'
                $server = stream_socket_server('tcp://127.0.0.1:0');
                if(!$server) {
                    exit(1);
                }
                echo stream_socket_get_name($server, false), PHP_EOL;
                for($i = 0; $i < 5; ++$i) {
                    $client = stream_socket_accept($server, 5);
                    if(!$client) {
                        exit(2);
                    }
                    stream_set_timeout($client, 5);
                    [$method, $target] = explode(' ', trim(fgets($client)), 3);
                    $headers = [];
                    while(($header = fgets($client)) !== false && trim($header) !== '') {
                        [$name, $value] = explode(':', $header, 2);
                        $headers[strtolower($name)] = trim($value);
                    }
                    $length = (int) ($headers['content-length'] ?? 0);
                    $body = $length ? stream_get_contents($client, $length) : '';
                    if(str_starts_with($target, '/redirect')) {
                        fwrite($client, "HTTP/1.1 302 Found\r\nLocation: /echo\r\nX-Redirect-Only: yes\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
                    }
                    else {
                        $payload = json_encode(compact('method', 'target', 'headers', 'body'), JSON_THROW_ON_ERROR);
                        fwrite($client, "HTTP/1.1 422 Unprocessable Content\r\nContent-Type: application/json\r\n"
                            ."X-Echo: local:fixture\r\nContent-Length: ".strlen($payload)."\r\nConnection: close\r\n\r\n".$payload);
                    }
                    fclose($client);
                }
                PHP;
            $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['file', 'php://stderr', 'w']], $pipes);
            if(!is_resource($process)) {
                throw new RuntimeException('Unable to start the HTTP fixture.');
            }

            try {
                stream_set_timeout($pipes[1], 5);
                $address = fgets($pipes[1]);
                if($address === false || !preg_match('/^127\.0\.0\.1:\d+$/', trim($address))) {
                    throw new RuntimeException('The HTTP fixture did not publish a loopback address.');
                }
                $base = 'http://'.trim($address);
                $get = (new HttpRequest("GET {$base}/echo HTTP/1.1", [], ['q' => 'two words']))->send();
                $json = (new HttpRequest("POST {$base}/echo HTTP/1.1", [
                    'Content-Type' => 'application/vnd.api+json',
                    'X-Test' => 'kept'
                ], ['enabled' => true]))->send();
                $form = (new HttpRequest("POST {$base}/echo HTTP/1.1", [], ['name' => 'two words']))->send();
                $redirected = (new HttpRequest("GET {$base}/redirect HTTP/1.1"))->send();
                return [
                    $get->body(), $json->body(), $form->body(),
                    $redirected->statusCode(), $redirected->header('X-Echo'),
                    $redirected->getHeader('X-Redirect-Only', null), $redirected->body()['target']
                ];
            }
            finally {
                fclose($pipes[1]);
                proc_terminate($process);
                proc_close($process);
            }
        },
        'assert' => static function($result) {
            [$get, $json, $form, $status, $echo, $intermediate, $target] = $result;
            return $get['method'] === 'GET' && $get['target'] === '/echo?q=two+words' && $get['body'] === ''
                && $get['headers']['x-requested-with'] === 'XMLHttpRequest'
                && $json['method'] === 'POST' && json_decode($json['body'], true) === ['enabled' => true]
                && $json['headers']['content-type'] === 'application/vnd.api+json' && $json['headers']['x-test'] === 'kept'
                && (int) $json['headers']['content-length'] === strlen($json['body'])
                && $form['body'] === 'name=two+words' && $form['headers']['content-type'] === 'application/x-www-form-urlencoded'
                && $status === 422 && $echo === 'local:fixture' && $intermediate === null && $target === '/echo';
        }
    ]
];
