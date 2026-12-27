<?php

declare(strict_types=1);

/*
 * Deployment over SSH: "dep deploy staging", "dep rollback staging". What the servers need: docs/deployment.md.
 *
 * A release contains TYPO3 and the finished website (folder "website"), and one symlink switches both.
 */

namespace Deployer;

use Deployer\Exception\GracefulShutdownException;

require 'recipe/typo3.php';

// ---- Servers of this project ----

host('staging')
    ->setHostname('staging.example.com')
    ->set('deploy_path', '/var/www/staging');

host('production')
    ->setHostname('www.example.com')
    ->set('deploy_path', '/var/www/production');

set('remote_user', 'deploy');
// The user of PHP on the server. It may only write to "writable_dirs".
set('http_user', 'www-data');
// Name of the systemd service of the website, and its address on the server itself
set('website_service', 'website-{{alias}}');
set('website_url', 'http://127.0.0.1:3000/');

// ---- The same for every project ----

set('keep_releases', 5);
// Exactly the last commit on this computer. The server needs no access to the repository.
set('update_code_strategy', 'local_archive');
set('sub_directory', 'cms');
// The recipe shares settings.php as well, but here it belongs to Git.
set('shared_files', ['.env']);
set('shared_dirs', [
    'public/fileadmin',
    'public/typo3temp/assets',
    'var/lock',
    'var/log',
    'var/session',
    'var/spool',
]);
set('writable_dirs', ['public/typo3temp', 'var', 'var/cache', ...get('shared_dirs')]);

desc('Stops before anything changes if the variables are missing');
task('server:check', function (): void {
    if (!test('[ -s {{deploy_path}}/shared/.env ]')) {
        throw new GracefulShutdownException(parse('{{alias}}: {{deploy_path}}/shared/.env is missing or empty, see docs/deployment.md'));
    }
});

desc('Builds the website of the last commit on this computer');
task('website:build', function (): void {
    $directory = __DIR__ . '/var/website-build';
    // A folder of its own: uncommitted changes stay out, and the website of DDEV keeps running.
    runLocally("rm -rf $directory && mkdir -p $directory");
    runLocally("git -C \"\$(git rev-parse --show-toplevel)\" archive {{target}}:frontend | tar -x -C $directory");
    runLocally("cd $directory && npm ci --no-audit --no-fund && npm run build", timeout: 900);
})->once();

desc('Uploads the website into the new release');
task('website:upload', function (): void {
    upload(__DIR__ . '/var/website-build/.output/', '{{release_path}}/website/');
});

desc('Sets up TYPO3, or an empty database on the first deployment');
task('typo3:update', function (): void {
    cd('{{release_path}}');
    if (test('[ -L {{current_path}} ]')) {
        writeln(run('build/deploy.sh', timeout: 900));
        return;
    }
    $password = getenv('ADMIN_PASSWORD') ?: askHiddenResponse('First deployment. Password for the new administrator account:');
    if ((string)$password === '') {
        throw new GracefulShutdownException('The first deployment needs a password for the administrator account: run it on your computer, or set ADMIN_PASSWORD');
    }
    writeln(run('ADMIN_PASSWORD=%password% build/setup.sh', secrets: ['password' => quote((string)$password)], timeout: 900));
});

desc('Restarts the website, flushes the pages and waits for an answer');
task('website:start', function (): void {
    // Until the switch the old release has still filled the shared cache.
    run('cd {{current_path}} && vendor/bin/typo3 cache:flush --group pages');
    run('sudo systemctl restart {{website_service}}');
    run('for i in $(seq 30); do curl -sf -o /dev/null {{website_url}} && exit 0; sleep 1; done; echo "No answer from {{website_url}}"; exit 1');
});

desc('Switches to the new release, and back if the website does not answer');
task('release:switch', function (): void {
    $before = test('[ -L {{current_path}} ]') ? run('readlink {{current_path}}') : '';
    invoke('deploy:symlink');
    try {
        invoke('website:start');
    } catch (\Throwable $error) {
        if ($before !== '') {
            warning("The website does not answer, back to $before");
            run('touch {{current_path}}/BAD_RELEASE');
            run("cd {{deploy_path}} && {{bin/symlink}} $before {{current_path}}");
            invoke('website:start');
        }
        throw $error;
    }
});
after('rollback', 'website:start');

desc('Marks a release that never went live, otherwise "rollback" would switch to it');
task('release:discard', function (): void {
    run('[ ! -L {{deploy_path}}/release ] || touch {{deploy_path}}/release/BAD_RELEASE');
})->hidden();
after('deploy:failed', 'release:discard');

desc('Deploys TYPO3 and the website');
task('deploy', [
    'server:check',
    'website:build',
    'deploy:info',
    'deploy:setup',
    'deploy:lock',
    'deploy:release',
    'deploy:update_code',
    'deploy:shared',
    'deploy:writable',
    'deploy:vendors',
    'website:upload',
    'typo3:update',
    'release:switch',
    'deploy:unlock',
    'deploy:cleanup',
    'deploy:success',
]);
