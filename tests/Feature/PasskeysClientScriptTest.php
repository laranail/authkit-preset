<?php

declare(strict_types=1);

function passkeysClientScript(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2) . '/resources/js/passkeys.js');
}

it('guards passkey redirects with a same-origin check', function (): void {
    $source = passkeysClientScript();

    expect($source)
        ->toContain('const sameOriginUrl = (target) => {')
        ->toContain('const url = new URL(target, window.location.origin);')
        ->toContain('return url.origin === window.location.origin ? url.href : null;')
        ->toContain('const redirect = response?.redirect ? sameOriginUrl(response.redirect) : null;')
        ->toContain('window.location.assign(redirect);')
        ->not->toContain('window.location.assign(response.redirect)')
        ->toMatch('/catch\s*\{\s*return null;\s*\}/');
});

it('guards the passkey deletion flow against missing elements', function (): void {
    $source = passkeysClientScript();

    expect($source)
        ->toContain('if (error) {')
        ->toContain('if (!input?.value) {')
        ->toContain('input?.focus();')
        ->toContain('if (!deletionDialog) {')
        ->toContain('if (deletionConfirmationError) {')
        ->toContain('deletionPasswordInput?.focus();')
        ->toContain('deletionDialog?.close()')
        ->toContain('if (!passkeyToDelete?.dataset.passkeyDeleteUrl) {');
});

it('rejects off-origin, javascript:, and unparseable redirect targets', function (): void {
    $node = trim((string) shell_exec('command -v node 2>/dev/null'));

    if ($node === '') {
        $this->markTestSkipped('Node.js is not available to execute the shipped passkey client.');
    }

    $scriptPath = sys_get_temp_dir() . '/authkit-preset-passkeys-client-' . bin2hex(random_bytes(8)) . '.mjs';
    $sourcePath = dirname(__DIR__, 2) . '/resources/js/passkeys.js';

    $script = <<<'JS'
import assert from 'node:assert/strict';
import fs from 'node:fs';

const source = fs.readFileSync(process.env.PASSKEYS_CLIENT_SOURCE, 'utf8')
    .replace(/^import \{ Passkeys \} from '@laravel\/passkeys';\s*$/m, '');

const calls = { assign: [], reload: 0 };
const window = {
    location: {
        origin: 'https://app.example',
        assign: (url) => calls.assign.push(url),
        reload: () => { calls.reload += 1; },
    },
};
const document = {
    readyState: 'complete',
    querySelector: () => null,
    querySelectorAll: () => [],
    addEventListener: () => {},
};
const Passkeys = {
    isSupported: () => false,
    isAutofillSupported: () => false,
};

const handleSuccess = new Function('document', 'window', 'Passkeys', `${source}\nreturn handleSuccess;`)(document, window, Passkeys);

const rejected = [
    'https://evil.example/phish',
    '//evil.example/phish',
    'javascript:alert(1)',
    'data:text/html,<script>alert(1)</script>',
    'http://app.example/auth/dashboard',
    'http://[::1',
    'https://',
];

for (const redirect of rejected) {
    calls.assign.length = 0;
    calls.reload = 0;
    handleSuccess({ redirect });
    assert.equal(calls.assign.length, 0, `off-origin redirect must not be followed: ${redirect}`);
    assert.equal(calls.reload, 1, `rejected redirect must fall back to reload: ${redirect}`);
}

calls.assign.length = 0;
calls.reload = 0;
handleSuccess({});
assert.equal(calls.assign.length, 0);
assert.equal(calls.reload, 1);

calls.assign.length = 0;
calls.reload = 0;
handleSuccess({ redirect: '/auth/dashboard' });
assert.deepEqual(calls.assign, ['https://app.example/auth/dashboard']);
assert.equal(calls.reload, 0);

calls.assign.length = 0;
calls.reload = 0;
handleSuccess({ redirect: 'https://app.example/auth/dashboard?from=passkey' });
assert.deepEqual(calls.assign, ['https://app.example/auth/dashboard?from=passkey']);
assert.equal(calls.reload, 0);
JS;

    file_put_contents($scriptPath, $script);

    try {
        $command = 'PASSKEYS_CLIENT_SOURCE=' . escapeshellarg($sourcePath) . ' ' . escapeshellarg($node) . ' ' . escapeshellarg($scriptPath) . ' 2>&1';
        $output = [];
        $exitCode = 0;

        exec($command, $output, $exitCode);

        expect($exitCode)->toBe(0, implode("\n", $output));
    } finally {
        unlink($scriptPath);
    }
});
