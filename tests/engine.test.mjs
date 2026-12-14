// Engine-Tests (includes/engine/) in PHP 8.2 über Docker. `npm test`; ohne Docker wird übersprungen.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const REPO = join(dirname(fileURLToPath(import.meta.url)), '..');

test('PHP: Engine (Docker)', (t) => {
	const r = spawnSync('docker', ['run', '--rm', '-v', `${REPO}:/app:ro`, 'php:8.2-cli-alpine', 'php', '/app/tests/engine.php'], {
		encoding: 'utf8',
		env: { ...process.env, MSYS_NO_PATHCONV: '1' },
	});
	if (r.error || (r.status !== 0 && !/PHP-Prüfungen/.test(r.stdout))) {
		t.skip(`Docker nicht verfügbar: ${r.error?.message || r.stderr.trim().split('\n').pop()}`);
		return;
	}
	console.log(r.stdout.trim());
	assert.equal(r.status, 0, r.stdout + r.stderr);
});
