<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\Writer\FileWriter;

defined('TYPO3') or die();

/*
 * Values that differ per environment come from environment variables, see docs/deployment.md.
 */
(static function (): void {
    $env = static fn(string $name, string $default = ''): string => getenv($name) !== false ? (string)getenv($name) : $default;
    $configuration = &$GLOBALS['TYPO3_CONF_VARS'];

    $connection = &$configuration['DB']['Connections']['Default'];
    $connection['host'] = $env('TYPO3_DB_HOST', '127.0.0.1');
    $connection['port'] = (int)$env('TYPO3_DB_PORT', '3306');
    $connection['dbname'] = $env('TYPO3_DB_NAME');
    $connection['user'] = $env('TYPO3_DB_USER');
    $connection['password'] = $env('TYPO3_DB_PASSWORD');

    // Signed links, form state and tokens depend on this key. TYPO3 itself accepts an empty one.
    $encryptionKey = $env('TYPO3_ENCRYPTION_KEY');
    if (strlen($encryptionKey) < 64) {
        throw new RuntimeException('Set TYPO3_ENCRYPTION_KEY to at least 64 random characters: openssl rand -hex 48', 1798000001);
    }
    $configuration['SYS']['encryptionKey'] = $encryptionKey;
    $configuration['BE']['installToolPassword'] = $env('TYPO3_INSTALL_TOOL_PASSWORD_HASH');

    foreach ([
        'TYPO3_MAIL_TRANSPORT' => 'transport',
        'TYPO3_MAIL_SMTP_SERVER' => 'transport_smtp_server',
        'TYPO3_MAIL_SMTP_USERNAME' => 'transport_smtp_username',
        'TYPO3_MAIL_SMTP_PASSWORD' => 'transport_smtp_password',
        'TYPO3_MAIL_FROM_ADDRESS' => 'defaultMailFromAddress',
        'TYPO3_MAIL_FROM_NAME' => 'defaultMailFromName',
    ] as $variable => $option) {
        if ($env($variable) !== '') {
            $configuration['MAIL'][$option] = $env($variable);
        }
    }

    // The website waits 20 seconds for a form, PHP a minute for the mail server. Visitors would read that sending failed, and the mail leaves afterwards.
    ini_set('default_socket_timeout', '10');

    if ($env('TYPO3_TRUSTED_HOSTS') !== '') {
        $configuration['SYS']['trustedHostsPattern'] = $env('TYPO3_TRUSTED_HOSTS');
    }

    // The backend only over HTTPS, except in an installation without TLS such as in CI. TYPO3 then also sends Strict-Transport-Security there.
    $configuration['BE']['lockSSL'] = !str_starts_with($env('TYPO3_BASE_URL'), 'http://');
    // Receives a mail after several failed logins.
    $configuration['BE']['warning_email_addr'] = $env('TYPO3_WARNING_EMAIL');

    // Editors log in at the address of TYPO3, but preview pages at the address of the website.
    $configuration['BE']['cookieDomain'] = $env('TYPO3_BACKEND_COOKIE_DOMAIN');

    // The website is such a proxy as well. Without this all visitors would share one IP address, and with it every rate limit.
    if ($env('TYPO3_REVERSE_PROXY_IP') !== '') {
        $configuration['SYS']['reverseProxyIP'] = $env('TYPO3_REVERSE_PROXY_IP');
        // Over plain HTTP TYPO3 would take every request for HTTPS, find no matching site and answer 404.
        if (str_starts_with($env('TYPO3_BASE_URL'), 'https://')) {
            $configuration['SYS']['reverseProxySSL'] = $env('TYPO3_REVERSE_PROXY_IP');
        }
        $configuration['SYS']['reverseProxyHeaderMultiValue'] = 'last';
    }

    if (Environment::getContext()->isDevelopment()) {
        $configuration['BE']['debug'] = true;
        $configuration['FE']['debug'] = true;
        $configuration['SYS']['devIPmask'] = '*';
        $configuration['SYS']['displayErrors'] = 1;
        $configuration['SYS']['trustedHostsPattern'] = '.*';
        $configuration['LOG']['TYPO3']['CMS']['deprecations']['writerConfiguration'][LogLevel::NOTICE][FileWriter::class]['disabled'] = false;
    }
})();
