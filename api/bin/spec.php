<?php

declare(strict_types=1);

// This script writes docs/openapi.yaml from the attributes. The composer spec command runs this.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Docs\SpecFile;

$path = SpecFile::path();

if (!is_dir(dirname($path))) {
    fwrite(STDERR, 'The folder ' . dirname($path) . " isn't there. Compose mounts docs/ at /docs.\n");
    exit(1);
}

file_put_contents($path, SpecFile::build());
echo "Wrote {$path}.\n";
