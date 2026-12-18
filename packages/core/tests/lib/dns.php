<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Licensed under GNU LGPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\dns\Dns;
use equal\dns\DnsApi;
use equal\dns\DnsRecordHelper;
use equal\dns\DnsRfc;
use equal\dns\api\DnsApiOvh;
use equal\http\HttpRequest;
use equal\http\HttpResponse;

$dnsError = function(callable $run) {
    try {
        $run();
    }
    catch(Exception $exception) {
        return [$exception->getMessage(), $exception->getCode()];
    }
    return null;
};

$dnsRecord = ['zone' => 'example.test', 'name' => 'www', 'value' => '192.0.2.10', 'ttl' => 120];

$makeDnsApi = function(array $responses, array $config = []) {
    return new class($responses, $config) extends DnsApi {
        public array $requests = [];

        public function __construct(private array $responses, array $config) {
            parent::__construct($config + [
                'base_url' => 'https://api.example.test/v1/',
                'auth' => ['type' => 'none'],
                'provider' => 'fixture',
                'endpoints' => [
                    'list_records' => [
                        'path' => '/zones/@zone/records',
                        'query' => ['name' => '@subdomain', 'type' => '@type', '?unused' => '@missing'],
                        'response_path' => 'data.items'
                    ],
                    'read_record' => ['path' => '/zones/@zone/records/@id'],
                    'create_record' => [
                        'method' => 'POST', 'path' => '/zones/@zone/records',
                        'body' => [
                            'record.name' => '@name', 'record.target' => '@target',
                            'record.settings' => ['ttl' => '@ttl', 'active' => true],
                            '?record.priority' => '@priority'
                        ]
                    ],
                    'update_record' => ['method' => 'PUT', 'path' => '/zones/@zone/records/@id', 'body' => ['ttl' => '@ttl']],
                    'delete_record' => ['method' => 'DELETE', 'path' => '/zones/@zone/records/@id'],
                    'refresh_zone' => ['method' => 'POST', 'path' => '/zones/@zone/refresh']
                ]
            ]);
        }

        protected function sendRequest(string $method, string $url, ?string $raw_body = null, array $options = []) {
            $request = new HttpRequest();
            $this->applyAuthentication($request, $method, $url, $raw_body ?? '', $options);
            $this->requests[] = [$method, $url, $raw_body, $request->getHeaders(true)];

            if(!$this->responses) {
                throw new LogicException('Unexpected DNS API request.');
            }
            [$status, $body] = array_shift($this->responses);
            return new HttpResponse($status, ['Content-Type' => 'application/json'], $body);
        }
    };
};

$tests = [
    '1001' => [
        'description' => 'Normalize a record from an absolute name and preserve its options.',
        'act'         => fn() => DnsRecordHelper::normalizeRecord([
            'zone' => ' Example.Test. ', 'subdomain' => 'WWW.Example.Test.', 'type' => ' a ',
            'target' => ' 192.0.2.10 ', 'ttl' => '120', 'priority' => 0, 'options' => ['fixture' => true]
        ], ['allowed_zones' => 'other.test, EXAMPLE.TEST.']),
        'assert'      => fn($record) => $record === [
            'zone' => 'example.test', 'name' => 'www', 'subdomain' => 'www', 'fqdn' => 'www.example.test',
            'type' => 'A', 'value' => '192.0.2.10', 'target' => '192.0.2.10', 'ttl' => 120,
            'priority' => 0, 'options' => ['fixture' => true]
        ]
    ],
    '1002' => [
        'description' => 'Normalize apex aliases and keep relative names in the requested zone.',
        'act'         => fn() => [
            DnsRecordHelper::normalizeCriteria(['zone' => 'EXAMPLE.TEST.', 'name' => '@']),
            DnsRecordHelper::buildFqdn('example.test', 'Example.Test.'),
            DnsRecordHelper::buildFqdn('example.test', 'mail.dev')
        ],
        'assert'      => fn($values) => $values === [
            ['zone' => 'example.test', 'name' => '', 'subdomain' => '', 'fqdn' => 'example.test', 'type' => 'A'],
            'example.test', 'mail.dev.example.test'
        ]
    ],
    '1003' => [
        'description' => 'Normalize and deduplicate configured zones and record types.',
        'act'         => fn() => [
            DnsRecordHelper::normalizeStringList('Example.Test., , OTHER.TEST, example.test'),
            DnsRecordHelper::normalizeStringList([' a ', 'AAAA', '', 'A'], true)
        ],
        'assert'      => fn($values) => $values === [['example.test', 'other.test'], ['A', 'AAAA']]
    ],
    '1004' => [
        'description' => 'Accept IPv6, canonical names, text, and mail exchange records at the configured default TTL.',
        'act'         => function() {
            $targets = ['AAAA' => '2001:db8::1', 'CNAME' => 'alias.example.test.', 'TXT' => str_repeat('a', 255), 'MX' => '10 mx.example.test.'];
            $result = [];
            foreach($targets as $type => $target) {
                $record = DnsRecordHelper::normalizeRecord([
                    'zone' => 'example.test', 'name' => '@', 'type' => $type, 'target' => $target
                ], ['supported_types' => array_keys($targets), 'min_ttl' => 180, 'default_ttl' => 180]);
                $result[$type] = [$record['value'], $record['ttl']];
            }
            return $result;
        },
        'assert'      => fn($records) => $records === [
            'AAAA' => ['2001:db8::1', 180], 'CNAME' => ['alias.example.test.', 180],
            'TXT' => [str_repeat('a', 255), 180], 'MX' => ['10 mx.example.test.', 180]
        ]
    ],
    '1005' => [
        'description' => 'Report missing fields, disallowed zones, and unsupported record types.',
        'act'         => fn() => [
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['zone' => '', 'name' => '@'] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord($dnsRecord, ['allowed_zones' => ['other.test']])),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['type' => ''] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['type' => 'MX'] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['zone' => 'example.test', 'value' => '192.0.2.10'])),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['value' => ' '] + $dnsRecord))
        ],
        'assert'      => fn($result) => $result === [
            ['missing_dns_zone', EQ_ERROR_MISSING_PARAM], ['dns_zone_not_allowed', EQ_ERROR_NOT_ALLOWED],
            ['missing_dns_record_type', EQ_ERROR_MISSING_PARAM], ['unsupported_dns_record_type', EQ_ERROR_INVALID_PARAM],
            ['missing_dns_record_name', EQ_ERROR_MISSING_PARAM], ['missing_dns_record_value', EQ_ERROR_MISSING_PARAM]
        ]
    ],
    '1006' => [
        'description' => 'Reject invalid labels, oversized names, and TTLs below the configured limit.',
        'act'         => fn() => [
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['name' => '-www'] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['name' => 'a..b'] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['name' => str_repeat('a', 64)] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['name' => implode('.', array_fill(0, 5, str_repeat('a', 55)))] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['ttl' => '1.5'] + $dnsRecord)),
            $dnsError(fn() => DnsRecordHelper::normalizeRecord(['ttl' => 59] + $dnsRecord))
        ],
        'assert'      => fn($result) => $result === array_merge(
            array_fill(0, 4, ['invalid_dns_record_name', EQ_ERROR_INVALID_PARAM]),
            array_fill(0, 2, ['invalid_dns_record_ttl', EQ_ERROR_INVALID_PARAM])
        )
    ],
    '1007' => [
        'description' => 'Reject record values that do not match the requested record type.',
        'act'         => function() use($dnsError, $dnsRecord) {
            $invalid = ['A' => '2001:db8::1', 'AAAA' => '192.0.2.10', 'CNAME' => 'bad..test.', 'TXT' => str_repeat('a', 256), 'MX' => 'mx.example.test'];
            $result = [];
            foreach($invalid as $type => $value) {
                $result[] = $dnsError(fn() => DnsRecordHelper::normalizeRecord(
                    ['type' => $type, 'value' => $value] + $dnsRecord,
                    ['supported_types' => array_keys($invalid)]
                ));
            }
            return $result;
        },
        'assert'      => fn($result) => $result === array_fill(0, 5, ['invalid_dns_record_value', EQ_ERROR_INVALID_PARAM])
    ],
    '2001' => [
        'description' => 'Create and refresh a REST record using nested payload mappings and optional fields.',
        'act'         => function() use($makeDnsApi, $dnsRecord) {
            $api = $makeDnsApi([[200, ['data' => ['items' => []]]], [201, ['id' => 42]], [204, '']]);
            return [$api->ensureRecord($dnsRecord), $api->requests];
        },
        'assert'      => function($result) {
            [$record, $requests] = $result;
            return $record['status'] === 'created' && $record['provider'] === 'fixture' && $record['provider_record_id'] === 42
                && $record['fqdn'] === 'www.example.test' && $record['raw_response'] === ['id' => 42]
                && array_column($requests, 0) === ['GET', 'POST', 'POST']
                && array_column($requests, 1) === [
                    'https://api.example.test/v1/zones/example.test/records?name=www&type=A',
                    'https://api.example.test/v1/zones/example.test/records',
                    'https://api.example.test/v1/zones/example.test/refresh'
                ]
                && $requests[0][2] === null && $requests[2][2] === null
                && json_decode($requests[1][2], true) === [
                    'record' => ['name' => 'www', 'target' => '192.0.2.10', 'settings' => ['ttl' => 120, 'active' => true]]
                ];
        }
    ],
    '2002' => [
        'description' => 'Leave an existing REST record unchanged when its value and TTL already match.',
        'act'         => function() use($makeDnsApi, $dnsRecord) {
            $api = $makeDnsApi([[200, ['data' => ['items' => [42]]]], [200, ['target' => '192.0.2.10', 'ttl' => '120']]]);
            return [$api->ensureRecord($dnsRecord), array_column($api->requests, 0)];
        },
        'assert'      => fn($result) => $result[0]['status'] === 'unchanged' && $result[0]['provider_record_id'] === 42
            && $result[1] === ['GET', 'GET']
    ],
    '2003' => [
        'description' => 'Update a changed REST record and refresh its zone.',
        'act'         => function() use($makeDnsApi, $dnsRecord) {
            $api = $makeDnsApi([
                [200, ['data' => ['items' => [['record_id' => 'id with space']]]]],
                [200, ['value' => '192.0.2.10', 'ttl' => 60]], [200, ['id' => 42]], [204, '']
            ]);
            return [$api->ensureRecord($dnsRecord), $api->requests];
        },
        'assert'      => fn($result) => $result[0]['status'] === 'updated' && $result[0]['provider_record_id'] === 'id with space'
            && array_column($result[1], 0) === ['GET', 'GET', 'PUT', 'POST']
            && $result[1][2][1] === 'https://api.example.test/v1/zones/example.test/records/id%20with%20space'
            && json_decode($result[1][2][2], true) === ['ttl' => 120]
    ],
    '2004' => [
        'description' => 'Reject duplicate records and existing records with no usable provider identifier.',
        'act'         => function() use($makeDnsApi, $dnsError, $dnsRecord) {
            $duplicate = $makeDnsApi([[200, ['data' => ['items' => [41, 42]]]]]);
            $missing_id = $makeDnsApi([[200, ['data' => ['items' => [['label' => 'fixture']]]]]]);
            return [
                $dnsError(fn() => $duplicate->ensureRecord($dnsRecord)),
                $dnsError(fn() => $missing_id->ensureRecord($dnsRecord)),
                count($duplicate->requests), count($missing_id->requests)
            ];
        },
        'assert'      => fn($result) => $result === [
            ['dns_record_conflict', EQ_ERROR_CONFLICT_OBJECT], ['missing_dns_record_id', EQ_ERROR_UNKNOWN], 1, 1
        ]
    ],
    '2005' => [
        'description' => 'Handle REST deletion, optional endpoints, and unsuccessful response statuses.',
        'act'         => function() use($makeDnsApi, $dnsError, $dnsRecord) {
            $api = $makeDnsApi([[204, ''], [422, ['error' => 'fixture']]]);
            $empty = $makeDnsApi([], ['endpoints' => []]);
            return [
                $api->deleteRecord(42, $dnsRecord),
                $dnsError(fn() => $api->getRecords('example.test', 'www')),
                $empty->refreshZone('example.test'),
                $dnsError(fn() => $empty->createRecord($dnsRecord)),
                array_column($api->requests, 0)
            ];
        },
        'assert'      => fn($result) => $result === [
            [], ['dns_request_failed', EQ_ERROR_UNKNOWN], [], ['unsupported_dns_operation', EQ_ERROR_INVALID_CONFIG], ['DELETE', 'GET']
        ]
    ],
    '2006' => [
        'description' => 'Construct raw REST requests with header, bearer, or basic authentication.',
        'act'         => function() use($makeDnsApi) {
            $api = $makeDnsApi([[202, ['ok' => true]], [202, ''], [202, '']]);
            $result = $api->request('post', '/probe', 'raw payload', [
                'auth' => ['type' => 'header', 'name' => 'X-Fixture-Key'],
                'api_key' => 'fake-key', 'query' => ['label' => 'a b']
            ]);
            $api->request('get', '/probe', null, ['auth' => ['type' => 'bearer'], 'api_key' => 'fake-token']);
            $api->request('get', '/probe', null, ['auth' => ['type' => 'basic'], 'api_key' => 'fake-secret']);

            return [$result, $api->requests];
        },
        'assert'      => fn($result) => $result === [
            ['status' => 202, 'body' => ['ok' => true]],
            [
                ['POST', 'https://api.example.test/v1/probe?label=a+b', 'raw payload', ['X-Fixture-Key' => 'fake-key']],
                ['GET', 'https://api.example.test/v1/probe', null, ['Authorization' => 'Bearer fake-token']],
                ['GET', 'https://api.example.test/v1/probe', null, ['Authorization' => 'Basic '.base64_encode('api:fake-secret')]]
            ]
        ]
    ],
    '2007' => [
        'description' => 'Reject missing API settings and unsupported authentication before sending a request.',
        'act'         => fn() => [
            $dnsError(fn() => (new DnsApi())->request('GET', '/probe')),
            $dnsError(fn() => (new DnsApi(['base_url' => 'https://api.example.test']))->request('GET', '/probe')),
            $dnsError(fn() => (new DnsApi(['base_url' => 'https://api.example.test']))->request('GET', '/probe', null, [
                'auth' => ['type' => 'header'], 'api_key' => 'fake-key'
            ])),
            $dnsError(fn() => (new DnsApi(['base_url' => 'https://api.example.test']))->request('GET', '/probe', null, [
                'auth' => ['type' => 'unknown']
            ]))
        ],
        'assert'      => fn($result) => $result === [
            ['missing_dns_api_url', EQ_ERROR_INVALID_CONFIG], ['missing_dns_api_key', EQ_ERROR_INVALID_CONFIG],
            ['missing_dns_auth_header', EQ_ERROR_INVALID_CONFIG], ['unsupported_dns_auth_type', EQ_ERROR_INVALID_CONFIG]
        ]
    ],
    '2008' => [
        'description' => 'Sign an OVH request using a fixed timestamp and synthetic credentials.',
        'act'         => function() {
            $api = new class(['application_key' => 'fixture-app', 'application_secret' => 'fixture-secret', 'consumer_key' => 'fixture-consumer']) extends DnsApiOvh {
                public function headersForFixture(): array {
                    $request = new HttpRequest();
                    $this->applyAuthentication(
                        $request, 'post', 'https://api.example.test/zones/example.test/refresh', '{}', ['timestamp' => 1700000000]
                    );
                    return $request->getHeaders(true);
                }
            };
            return $api->headersForFixture();
        },
        'assert'      => fn($headers) => $headers === [
            'X-Ovh-Application' => 'fixture-app',
            'X-Ovh-Consumer' => 'fixture-consumer',
            'X-Ovh-Timestamp' => '1700000000',
            'X-Ovh-Signature' => '$1$'.sha1('fixture-secret+fixture-consumer+POST+https://api.example.test/zones/example.test/refresh+{}+1700000000')
        ]
    ],
    '2009' => [
        'description' => 'Normalize supported REST record types and enforce the refresh zone allowlist.',
        'act'         => function() use($makeDnsApi, $dnsError) {
            $api = $makeDnsApi([[204, '']], ['supported_types' => ['a', 'AAAA'], 'allowed_zones' => ['example.test']]);
            return [
                $api->supports(' aaaa '), $api->supports('MX'),
                $dnsError(fn() => $api->refreshZone('')),
                $dnsError(fn() => $api->refreshZone('other.test')),
                $api->refreshZone('EXAMPLE.TEST.'),
                array_column($api->requests, 1)
            ];
        },
        'assert'      => fn($result) => $result === [
            true, false, ['missing_dns_zone', EQ_ERROR_MISSING_PARAM], ['dns_zone_not_allowed', EQ_ERROR_NOT_ALLOWED],
            [], ['https://api.example.test/v1/zones/example.test/refresh']
        ]
    ],
    '2010' => [
        'description' => 'Require OVH credentials when using the frontend DNS client.',
        'act'         => fn() => $dnsError(fn() => Dns::create('ovh', [
            'base_url' => 'https://api.example.test', 'application_key' => 'fixture-app'
        ])->request('GET', '/probe')),
        'assert'      => fn($error) => $error === ['missing_ovh_dns_config', EQ_ERROR_INVALID_CONFIG]
    ],
    '3001' => [
        'description' => 'Resolve configured zones and reject unsupported providers or disallowed zones.',
        'act'         => function() use($dnsError) {
            $manager = Dns::create(['zones' => ['example.test' => ['server' => 'ns.example.test', 'supported_types' => ['CAA']]]]);
            return [
                $manager->getRecords('EXAMPLE.TEST.', '@', 'CAA'),
                $manager->getRecords('example.test', '@', 'CAA'),
                $dnsError(fn() => $manager->refreshZone('other.test')),
                $dnsError(fn() => $manager->createRecord(['name' => '@'])),
                $dnsError(fn() => $manager->request('GET', '/probe')),
                $dnsError(fn() => Dns::create('unknown')),
                $dnsError(fn() => Dns::create(['provider' => '', 'zones' => ['example.test' => ['port' => 53]]])->refreshZone('example.test'))
            ];
        },
        'assert'      => fn($result) => $result === [
            [], [], ['dns_zone_not_allowed', EQ_ERROR_NOT_ALLOWED], ['missing_dns_zone', EQ_ERROR_MISSING_PARAM],
            ['dns_provider_not_created', EQ_ERROR_INVALID_CONFIG], ['unsupported_dns_provider', EQ_ERROR_INVALID_CONFIG],
            ['missing_dns_provider', EQ_ERROR_INVALID_CONFIG]
        ]
    ],
    '3002' => [
        'description' => 'Require valid RFC 2136 update configuration before invoking a command.',
        'act'         => fn() => [
            $dnsError(fn() => (new DnsRfc())->createRecord($dnsRecord)),
            $dnsError(fn() => (new DnsRfc(['server' => 'ns.example.test', 'key_name' => 'fixture', 'key_secret' => 'fixture', 'port' => 'invalid']))->updateRecord(42, $dnsRecord)),
            Dns::create('dns')->refreshZone('example.test'),
            (new DnsRfc(['supported_types' => ['A', 'AAAA']]))->supports(' aaaa ')
        ],
        'assert'      => fn($result) => $result === [
            ['missing_dns_update_config', EQ_ERROR_INVALID_CONFIG], ['invalid_dns_update_config', EQ_ERROR_INVALID_CONFIG], [], true
        ]
    ],
    '3003' => [
        'description' => 'Return unchanged RFC records and reject conflicts using stubbed lookup results.',
        'act'         => function() use($dnsError, $dnsRecord) {
            $rfc = new class extends DnsRfc {
                public array $records = [];

                public function getRecords(string $zone, string $name, string $type = 'A', array $options = []): array {
                    return $this->records;
                }
            };
            $rfc->records = [['value' => '192.0.2.10']];
            $unchanged = $rfc->ensureRecord($dnsRecord);
            $rfc->records[] = ['value' => '192.0.2.11'];

            return [$unchanged, $dnsError(fn() => $rfc->ensureRecord($dnsRecord))];
        },
        'assert'      => fn($result) => $result[0]['status'] === 'unchanged' && $result[0]['provider'] === 'dns'
            && $result[0]['raw_response'] === ['value' => '192.0.2.10']
            && $result[1] === ['dns_record_conflict', EQ_ERROR_CONFLICT_OBJECT]
    ]
];

if(PHP_OS_FAMILY !== 'Windows' && function_exists('exec')) {
    $withDnsUpdater = function(callable $run, int $exit_code = 0) {
        $directory = sys_get_temp_dir().'/equal-dns-'.bin2hex(random_bytes(6));
        if(!mkdir($directory, 0700)) {
            throw new RuntimeException('Unable to create the DNS fixture directory.');
        }
        $program = $directory.'/update-helper';
        $script = <<<'SH'
#!/bin/sh
set -eu
[ "$1" = "-k" ]
cat "$3" > "$0.update"
cat "$2" > "$0.key"
printf '%s\n' "$2" "$3" > "$0.paths"
exit "$(cat "$0.status")"
SH;
        try {
            if(file_put_contents($program, $script."\n") === false || !chmod($program, 0700)
                || file_put_contents($program.'.status', (string) $exit_code) === false) {
                throw new RuntimeException('Unable to prepare the DNS fixture command.');
            }
            return $run($program);
        }
        finally {
            foreach(['', '.status', '.update', '.key', '.paths'] as $suffix) {
                if(is_file($program.$suffix)) {
                    unlink($program.$suffix);
                }
            }
            rmdir($directory);
        }
    };

    $tests['4001'] = [
        'description' => 'Build RFC 2136 create, replace, and delete commands with zone-specific settings.',
        'act'         => fn() => $withDnsUpdater(function($program) use($dnsRecord) {
            $dns = Dns::create('dns', [
                'providers' => ['rfc2136' => ['server' => 'ns.example.test', 'key_secret' => 'Zml4dHVyZQ==']],
                'zones' => ['example.test' => [
                    'credentials' => ['key_name' => 'fixture-key'],
                    'port' => 5353,
                    'nsupdate_bin' => $program
                ]]
            ]);
            $created = $dns->createRecord($dnsRecord);
            $add = file_get_contents($program.'.update');
            $updated = $dns->updateRecord(null, ['value' => '192.0.2.20'] + $dnsRecord);
            $replace = file_get_contents($program.'.update');
            $deleted = $dns->deleteRecord(null, $dnsRecord);
            $delete = file_get_contents($program.'.update');
            $temporary = file($program.'.paths', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            return [
                [$created['status'], $updated['status'], $deleted['status']],
                $add, $replace, $delete, file_get_contents($program.'.key'),
                array_map('file_exists', $temporary)
            ];
        }),
        'assert'      => function($result) {
            $prefix = "server ns.example.test 5353\nzone example.test\n";
            return $result === [
                ['created', 'updated', 'deleted'],
                $prefix."update add www.example.test. 120 A 192.0.2.10\nsend\n",
                $prefix."update delete www.example.test. A\nupdate add www.example.test. 120 A 192.0.2.20\nsend\n",
                $prefix."update delete www.example.test. A\nsend\n",
                "key \"fixture-key\" {\n    algorithm hmac-sha256;\n    secret \"Zml4dHVyZQ==\";\n};\n",
                [false, false]
            ];
        }
    ];
    $tests['4002'] = [
        'description' => 'Quote text record values and remove temporary files after an update command fails.',
        'act'         => fn() => $withDnsUpdater(function($program) use($dnsError, $dnsRecord) {
            $rfc = new DnsRfc([
                'server' => 'ns.example.test', 'key_name' => 'fixture', 'key_secret' => 'Zml4dHVyZQ==',
                'nsupdate_bin' => $program, 'supported_types' => ['TXT']
            ]);
            $error = $dnsError(fn() => $rfc->createRecord(['type' => 'TXT', 'value' => 'sample "text"'] + $dnsRecord));
            $temporary = file($program.'.paths', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

            return [$error, file_get_contents($program.'.update'), array_map('file_exists', $temporary)];
        }, 1),
        'assert'      => fn($result) => $result[0] === ['dns_update_failed', EQ_ERROR_UNKNOWN]
            && str_contains($result[1], 'update add www.example.test. 120 TXT "sample \"text\""')
            && $result[2] === [false, false]
    ];
    $tests['4003'] = [
        'description' => 'Distinguish a newly ensured RFC record from a replacement using stubbed lookups.',
        'act'         => fn() => $withDnsUpdater(function($program) use($dnsRecord) {
            $rfc = new class([
                'server' => 'ns.example.test', 'key_name' => 'fixture', 'key_secret' => 'Zml4dHVyZQ==', 'nsupdate_bin' => $program
            ]) extends DnsRfc {
                public array $records = [];

                public function getRecords(string $zone, string $name, string $type = 'A', array $options = []): array {
                    return $this->records;
                }
            };
            $created = $rfc->ensureRecord($dnsRecord);
            $rfc->records = [['value' => '192.0.2.10']];
            $updated = $rfc->ensureRecord(['value' => '192.0.2.20'] + $dnsRecord);

            return [$created['status'], $updated['status'], file_get_contents($program.'.update')];
        }),
        'assert'      => fn($result) => $result === [
            'created', 'updated',
            "server ns.example.test 53\nzone example.test\nupdate delete www.example.test. A\n"
                ."update add www.example.test. 120 A 192.0.2.20\nsend\n"
        ]
    ];
}
