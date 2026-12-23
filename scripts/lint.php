<?php

declare(strict_types=1);

// Parses every PHP file with the active interpreter (TOKEN_PARSE raises on syntax errors).
$root = dirname(__DIR__);
$count = 0;

foreach (['src', 'tests', 'examples', 'scripts'] as $directory) {
    $path = $root . DIRECTORY_SEPARATOR . $directory;
    if (!is_dir($path)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        token_get_all((string) file_get_contents($file->getPathname()), TOKEN_PARSE);
        $count++;
    }
}

printf("PHP syntax valid: %d files\n", $count);
