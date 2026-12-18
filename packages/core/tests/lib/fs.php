<?php
/*
    This file is part of the eQual framework <http://www.github.com/equalframework/equal>
    Some Rights Reserved, eQual framework, 2010-2026
    Original author(s): Cédric FRANCOYS
    Licensed under GNU GPL 3 license <http://www.gnu.org/licenses/>
*/

use equal\fs\FSManipulator;

$withFsDirectory = function(callable $run) {
    $previous_directory = getcwd();
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'equal-fs-'.bin2hex(random_bytes(8));
    if(!mkdir($directory, 0700)) {
        throw new RuntimeException('Unable to create the filesystem test directory.');
    }

    try {
        // Use relative paths so path validation does not depend on the location of the temp directory.
        if(!chdir($directory)) {
            throw new RuntimeException('Unable to enter the filesystem test directory.');
        }
        return $run();
    }
    finally {
        chdir($previous_directory);
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach($entries as $entry) {
            if($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            }
            else {
                unlink($entry->getPathname());
            }
        }
        rmdir($directory);
    }
};

$tests = [
    '1001' => [
        'description' => 'Pad filenames on the left and group their leading digits into directories.',
        'act'         => fn() => array_map([FSManipulator::class, 'getSegmentedPath'], ['123456', '12345678901', '7']),
        'assert'      => fn($paths) => $paths === ['123/123456', '012/345/678/012345678901', '007']
    ],
    '1002' => [
        'description' => 'Normalize separators and trim redundant slashes from a path.',
        'act'         => fn() => FSManipulator::getSanitizedPath('//reports\\2024///summary.txt//'),
        'assert'      => fn($path) => $path === 'reports/2024/summary.txt'
    ],
    '1003' => [
        'description' => 'Decode a path repeatedly before removing dot segments and null bytes.',
        'act'         => fn() => FSManipulator::getSanitizedPath('%252Fproject%252F%252E%252Fdata%2500.txt'),
        'assert'      => fn($path) => $path === 'project/data.txt'
    ],
    '1004' => [
        'description' => 'Preserve a literal percent sign that is not part of an escape sequence.',
        'act'         => fn() => FSManipulator::getSanitizedPath('docs/50%/readme.txt'),
        'assert'      => fn($path) => $path === 'docs/50%/readme.txt'
    ],
    '1005' => [
        'description' => 'Transliterate a filename and normalize punctuation and whitespace.',
        'act'         => fn() => FSManipulator::getSanitizedName(" --Résumé d'été -- FINAL! "),
        'assert'      => fn($name) => $name === 'resume_d_ete_final'
    ],
    '2001' => [
        'description' => 'Create all parent directories and accept the same path on a second call.',
        'act'         => fn() => $withFsDirectory(function() {
            $file = 'reports/current/summary.txt';
            FSManipulator::assertPath($file);
            FSManipulator::assertPath($file);

            return [is_dir(dirname($file)), file_exists($file)];
        }),
        'assert'      => fn($state) => $state === [true, false]
    ],
    '2002' => [
        'description' => 'Reject invalid paths before creating any directories.',
        'act'         => fn() => $withFsDirectory(function() {
            $paths = [
                '',
                'child/../another/file.txt',
                'child\\file.txt',
                "child/file\0.txt",
                'child with spaces/file.txt',
                str_repeat('a', 4097)
            ];
            $errors = [];
            foreach($paths as $path) {
                try {
                    FSManipulator::assertPath($path);
                }
                catch(Exception $exception) {
                    $errors[] = $exception->getMessage();
                }
            }

            return [$errors, array_values(array_diff(scandir('.'), ['.', '..']))];
        }),
        'assert'      => fn($result) => $result === [array_fill(0, 6, 'invalid_path'), []]
    ],
    '2003' => [
        'description' => 'Report when the requested parent path is already occupied by a file.',
        'act'         => fn() => $withFsDirectory(function() {
            file_put_contents('occupied', 'original');
            $error = null;
            try {
                FSManipulator::assertPath('occupied/report.txt');
            }
            catch(Exception $exception) {
                $error = $exception->getMessage();
            }

            return [$error, file_get_contents('occupied')];
        }),
        'assert'      => fn($result) => $result === ['path_exists_not_dir', 'original']
    ],
    '2004' => [
        'description' => 'Report a directory creation failure when an ancestor is a regular file.',
        'act'         => fn() => $withFsDirectory(function() {
            file_put_contents('occupied', 'original');
            try {
                @FSManipulator::assertPath('occupied/nested/report.txt');
            }
            catch(Exception $exception) {
                return $exception->getMessage();
            }

            return null;
        }),
        'assert'      => fn($error) => $error === 'cannot_create_dir'
    ],
    '3001' => [
        'description' => 'Flatten a directory recursively while skipping hidden files and directories.',
        'act'         => fn() => $withFsDirectory(function() {
            mkdir('files/nested', 0700, true);
            mkdir('files/.hidden');
            touch('files/README');
            touch('files/.ignored.txt');
            touch('files/.hidden/ignored.txt');
            touch('files/nested/report.txt');

            return FSManipulator::getDirFlatten('files');
        }),
        'assert'      => fn($paths) => $paths === ['README', 'nested/report.txt']
    ],
    '3002' => [
        'description' => 'Filter flattened paths by extension and prepend the requested prefix.',
        'act'         => fn() => $withFsDirectory(function() {
            mkdir('files/nested', 0700, true);
            touch('files/data.JSON');
            touch('files/notes.txt');
            touch('files/nested/image.png');
            touch('files/nested/table.csv');

            return FSManipulator::getDirFlatten('files', ['.json', 'csv'], 'export/');
        }),
        'assert'      => fn($paths) => $paths === ['export/data.JSON', 'export/nested/table.csv']
    ],
    '3003' => [
        'description' => 'List directories before files, with each group sorted by name.',
        'act'         => fn() => $withFsDirectory(function() {
            mkdir('files/z-dir', 0700, true);
            mkdir('files/b-dir');
            touch('files/c-file.txt');
            touch('files/a-file.txt');

            return FSManipulator::getDirListing('files');
        }),
        'assert'      => fn($entries) => $entries === ['b-dir', 'z-dir', 'a-file.txt', 'c-file.txt']
    ],
    '3004' => [
        'description' => 'Return null for a directory listing of a missing path or regular file.',
        'act'         => fn() => $withFsDirectory(function() {
            touch('file.txt');

            return [FSManipulator::getDirListing('missing'), FSManipulator::getDirListing('file.txt')];
        }),
        'assert'      => fn($entries) => $entries === [null, null]
    ],
    '3005' => [
        'description' => 'Remove a nested directory tree and leave sibling files intact.',
        'act'         => fn() => $withFsDirectory(function() {
            mkdir('tree/nested', 0700, true);
            touch('tree/nested/file.txt');
            touch('tree/.hidden');
            touch('keep.txt');

            return [FSManipulator::removeDir('tree'), file_exists('tree'), is_file('keep.txt')];
        }),
        'assert'      => fn($state) => $state === [true, false, true]
    ],
    '3006' => [
        'description' => 'Remove a regular file and succeed when the path is already absent.',
        'act'         => fn() => $withFsDirectory(function() {
            touch('file.txt');

            return [FSManipulator::removeDir('file.txt'), file_exists('file.txt'), FSManipulator::removeDir('file.txt')];
        }),
        'assert'      => fn($state) => $state === [true, false, true]
    ],
    '4001' => [
        'description' => 'Return the file size and modification time from file metadata.',
        'act'         => fn() => $withFsDirectory(function() {
            file_put_contents('report.txt', 'content');
            touch('report.txt', 1700000000);
            $stat = FSManipulator::getFileStat('report.txt');

            return [$stat['size'], $stat['mtime'], FSManipulator::getLastChange('report.txt')];
        }),
        'assert'      => fn($metadata) => $metadata === [7, 1700000000, 1700000000]
    ],
    '4002' => [
        'description' => 'Read file content without changing binary bytes.',
        'act'         => fn() => $withFsDirectory(function() {
            file_put_contents('fixture.bin', "A\x00\xFF\r\n");

            return bin2hex(FSManipulator::getFileContent('fixture.bin'));
        }),
        'assert'      => fn($hex) => $hex === '4100ff0d0a'
    ],
    '4003' => [
        'description' => 'Choose the first unused numbered name without creating a file.',
        'act'         => fn() => $withFsDirectory(function() {
            $initial = FSManipulator::getTempName('export');
            touch('export000');
            touch('export001');
            touch('export003');
            $available = FSManipulator::getTempName('export');

            return [$initial, $available, file_exists($available)];
        }),
        'assert'      => fn($result) => $result === ['export000', 'export002', false]
    ],
    '4004' => [
        'description' => 'Read the final extension in lowercase and return an empty string when it is absent.',
        'act'         => fn() => array_map([FSManipulator::class, 'getExtension'], ['backup.tar.GZ', 'README', 'report.']),
        'assert'      => fn($extensions) => $extensions === ['gz', '', '']
    ],
    '4005' => [
        'description' => 'Look up a MIME type by file extension and return an empty string for unknown extensions.',
        'act'         => function() {
            $fs = new FSManipulator();

            return [$fs->getMimeType('image.PNG'), $fs->getMimeType('file.unknown')];
        },
        'assert'      => fn($types) => $types === ['image/png', '']
    ],
    '4006' => [
        'description' => 'Look up an extension by MIME type and return an empty string for unknown types.',
        'act'         => fn() => [
            FSManipulator::getExtensionFromMime('image/png'),
            FSManipulator::getExtensionFromMime('application/x-unknown')
        ],
        'assert'      => fn($extensions) => $extensions === ['png', '']
    ]
];
