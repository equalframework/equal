<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\http\HttpRequest;
use equal\http\HttpResponse;
use equal\php\Context;

$new_context = fn() => new class extends Context {
    public function __construct() {
        parent::__construct();
    }
};

$tests = [
    '1001' => [
        'description' => 'Context stores parameters and returns a fallback for an unset parameter.',
        'arrange'     => $new_context,
        'assert'      => function (Context $context) {
            return $context->get('missing', 'fallback') === 'fallback'
                && $context->set('enabled', false) === $context
                && $context->get('enabled', true) === false
                && $context->getPid() === getmypid();
        }
    ],

    '1002' => [
        'description' => 'Context builds and reuses a request with the URI and protocol from the PHP environment.',
        'arrange'     => $new_context,
        'act'         => function (Context $context) {
            // Initialize the shared request method and headers before changing the server fixture.
            Context::getInstance()->getHttpRequest();
            $server = $_SERVER;
            try {
                $_SERVER = array_replace($_SERVER, [
                    'HTTPS'           => 'on',
                    'HTTP_HOST'       => 'context.example.test:8443',
                    'SERVER_PORT'     => '8443',
                    'REQUEST_URI'     => '/items?page=2',
                    'SERVER_PROTOCOL' => 'HTTP/1.0'
                ]);
                $request = $context->getHttpRequest();

                return [$request->getUri(true), $request->getProtocol(), $context->httpRequest() === $request];
            }
            finally {
                $_SERVER = $server;
            }
        },
        'assert'      => fn($result) => $result === ['https://context.example.test:8443/items?page=2', 'HTTP/1.0', true]
    ],

    '1003' => [
        'description' => 'Context creates a default response and accepts replacement messages through its shorthands.',
        'arrange'     => $new_context,
        'act'         => function (Context $context) {
            $default = $context->httpResponse();
            $reuses_response = $context->getHttpResponse() === $default;
            $request = new HttpRequest('GET https://context.example.test/items HTTP/1.1');
            $response = new HttpResponse('HTTP/1.1 201 Created');
            $chain = $context->httpRequest($request)->httpResponse($response);

            return [
                $default->getProtocol(),
                $default->getStatusCode(),
                $reuses_response,
                $context->getHttpRequest() === $request,
                $context->getHttpResponse() === $response,
                $chain === $context
            ];
        },
        'assert'      => fn($result) => $result === ['HTTP/1.1', 200, true, true, true, true]
    ],

    '1004' => [
        'description' => 'Cloning a context isolates its parameters, request, response, and message headers.',
        'arrange'     => $new_context,
        'assert'      => function (Context $context) {
            $request = new HttpRequest('GET https://context.example.test/items HTTP/1.1', ['X-Test' => 'original']);
            $response = new HttpResponse('HTTP/1.1 200 OK');
            $context->set('operation', 'original')->setHttpRequest($request)->setHttpResponse($response);

            $copy = clone $context;
            $copy->set('operation', 'copy');
            $copy->getHttpRequest()->setHeader('X-Test', 'copy');
            $copy->getHttpResponse()->setStatus(202);

            return $copy->get('operation') === 'copy'
                && $context->get('operation') === 'original'
                && $copy->getHttpRequest() !== $request
                && $copy->getHttpRequest()->getHeader('X-Test') === 'copy'
                && $request->getHeader('X-Test') === 'original'
                && $copy->getHttpResponse() !== $response
                && $copy->getHttpResponse()->getStatusCode() === 202
                && $response->getStatusCode() === 200;
        }
    ]
];
