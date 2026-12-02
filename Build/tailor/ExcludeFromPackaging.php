<?php

declare(strict_types=1);

/**
 * What Tailor leaves out of the TER archive. Used by
 * .github/workflows/publish.yml via TYPO3_EXCLUDE_FROM_PACKAGING.
 *
 * Tailor matches case-insensitively: directories by the start of the path
 * relative to the extension root, files by the end of the file name.
 */
return [
    'directories' => [
        '.build',
        '.ddev',
        '.git',
        '.github',
        '.idea',
        '.phpunit.cache',
        '.vscode',
        'build',
        // Screenshots for GitHub and Packagist; not needed in an installation.
        'Documentation/Images',
        'node_modules',
        'public',
        'tailor-version-artefact',
        'tailor-version-upload',
        'tests',
        'typo3temp',
        'var',
        'vendor',
    ],
    'files' => [
        '.DS_Store',
        '.editorconfig',
        '.env',
        '.gitattributes',
        '.gitignore',
        '.php-cs-fixer.cache',
        '.php-cs-fixer.php',
        'composer.lock',
        'phpstan-baseline.neon',
        'phpstan.neon',
    ],
];
