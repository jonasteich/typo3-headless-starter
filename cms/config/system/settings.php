<?php
return [
    'BE' => [
        'debug' => false,
    ],
    'DB' => [
        'Connections' => [
            'Default' => [
                'charset' => 'utf8mb4',
                'defaultTableOptions' => [
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci',
                ],
                'driver' => 'mysqli',
            ],
        ],
    ],
    'EXTENSIONS' => [
        'backend' => [
            'backendFavicon' => '',
            'backendLogo' => '',
            'loginBackgroundImage' => '',
            'loginFootnote' => '',
            'loginHighlightColor' => '',
            'loginLogo' => '',
            'loginLogoAlt' => '',
        ],
        'redirects' => [
            'showCheckIntegrityInfoInReports' => '1',
            'showCheckIntegrityInfoInReportsSeconds' => '86400',
        ],
        'scheduler' => [
            'maxLifetime' => '10',
        ],
    ],
    'FE' => [
        'cacheHash' => [
            'enforceValidation' => true,
        ],
        'debug' => false,
        'disableNoCacheParameter' => true,
    ],
    'GFX' => [
        'imagefile_ext' => 'gif,jpg,jpeg,png,webp,avif,svg',
        'processor' => 'ImageMagick',
        'processor_enabled' => true,
        'processor_path' => '/usr/bin/',
    ],
    'HTTP' => [
        // Seconds. Without a limit TYPO3 waits for another system forever.
        'connect_timeout' => 5,
        'timeout' => 10,
    ],
    'LANG' => [
        'availableLocales' => [
            'de',
        ],
    ],
    'SYS' => [
        'devIPmask' => '',
        'displayErrors' => 0,
        'features' => [
            'frontend.cache.autoTagging' => true,
            'headless.storageProxy' => true,
            'security.backend.enforceContentSecurityPolicy' => true,
            'security.frontend.enforceContentSecurityPolicy' => true,
            'security.system.enforceAllowedFileExtensions' => true,
        ],
        'phpTimeZone' => 'Europe/Berlin',
        'sitename' => 'Headless Starter',
        'systemMaintainers' => [
            2,
        ],
    ],
];
