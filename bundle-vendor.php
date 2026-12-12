<?php

declare(strict_types=1);

/**
 * Copy the runtime dependencies of the Joomla component out of the project's
 * vendor directory, with an autoloader that covers those packages only.
 *
 * The project autoloader also registers the development tools. Shipping it
 * next to a subset of the packages makes it require files that are not in
 * the package, which is a fatal error as soon as it is loaded.
 *
 * Usage: php bundle-vendor.php <project-vendor-dir> <target-vendor-dir>
 */

/** Packages the component loads at runtime; their dependencies follow. */
const RUNTIME_PACKAGES = ['laminas/laminas-json-server'];

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php bundle-vendor.php <project-vendor-dir> <target-vendor-dir>\n");
    exit(1);
}

$sourceDir = rtrim($argv[1], '/');
$targetDir = rtrim($argv[2], '/');

$installed = json_decode((string) file_get_contents($sourceDir . '/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);

$available = [];
foreach ($installed['packages'] as $package) {
    $available[$package['name']] = $package;
}

$selected = [];
$queue = RUNTIME_PACKAGES;
while ($queue !== []) {
    $name = array_pop($queue);

    // Platform requirements (php, ext-*) are not packages
    if (isset($selected[$name]) || !isset($available[$name])) {
        continue;
    }

    $selected[$name] = $available[$name];
    array_push($queue, ...array_keys($available[$name]['require'] ?? []));
}

foreach (RUNTIME_PACKAGES as $name) {
    if (!isset($selected[$name])) {
        fwrite(STDERR, "[bundle] {$name} is not installed. Run 'composer install' before bundling.\n");
        exit(1);
    }
}

ksort($selected);

// Composer needs a project root to regenerate the autoloader in
$workDir = sys_get_temp_dir() . '/magebridge-bundle-' . bin2hex(random_bytes(6));
mkdir($workDir . '/vendor/composer', 0o777, true);

try {
    // The autoloader only covers packages the root package requires
    file_put_contents($workDir . '/composer.json', json_encode(
        ['require' => array_fill_keys(RUNTIME_PACKAGES, '*')],
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ));

    foreach ($selected as $name => $package) {
        // rsync creates the last path component only
        $vendorNameDir = dirname($workDir . '/vendor/' . $name);
        if (!is_dir($vendorNameDir)) {
            mkdir($vendorNameDir, 0o777, true);
        }
        run(['rsync', '-a', '--exclude=.git', $sourceDir . '/' . $name . '/', $workDir . '/vendor/' . $name . '/']);
    }

    file_put_contents($workDir . '/vendor/composer/installed.json', json_encode([
        'packages' => array_values($selected),
        'dev' => false,
        'dev-package-names' => [],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    run(['composer', 'dump-autoload', '--no-dev', '--optimize', '--no-interaction', '--quiet', '--working-dir', $workDir]);

    run(['rm', '-rf', $targetDir]);
    run(['mkdir', '-p', $targetDir]);
    run(['rsync', '-a', $workDir . '/vendor/', $targetDir . '/']);
} finally {
    run(['rm', '-rf', $workDir]);
}

echo '[bundle] vendor: ' . implode(', ', array_keys($selected)) . "\n";

/**
 * @param list<string> $command
 */
function run(array $command): void
{
    passthru(implode(' ', array_map('escapeshellarg', $command)), $status);

    if ($status !== 0) {
        throw new RuntimeException('Command failed: ' . $command[0]);
    }
}
