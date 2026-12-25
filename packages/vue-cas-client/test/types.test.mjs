/**
 * Apps get the SDK as TypeScript source, so their compiler checks it with their
 * settings. The tsconfig.json of this package has those of a new Vite project.
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { cpSync, mkdirSync, mkdtempSync, rmSync, symlinkSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const PACKAGE = fileURLToPath(new URL('..', import.meta.url));
const COMPILER = createRequire(import.meta.url).resolve('vue-tsc/bin/vue-tsc.js');

function assertCompiles(project) {
  const { status, stdout, stderr } = spawnSync(
    process.execPath,
    [COMPILER, '--noEmit', '--project', join(project, 'tsconfig.json')],
    { encoding: 'utf8' },
  );
  assert.equal(stdout + stderr, '');
  assert.equal(status, 0);
}

test('the sources compile with the settings of a new Vite project', () => {
  assertCompiles(PACKAGE);
});

test('the sources compile in an app without vue-router', (t) => {
  const app = mkdtempSync(join(tmpdir(), 'vue-cas-client-'));
  t.after(() => rmSync(app, { recursive: true }));

  for (const name of ['src', 'tsconfig.json']) {
    cpSync(join(PACKAGE, name), join(app, name), { recursive: true });
  }
  mkdirSync(join(app, 'node_modules'));
  for (const name of ['vue', 'pinia']) {
    symlinkSync(join(PACKAGE, 'node_modules', name), join(app, 'node_modules', name));
  }

  assertCompiles(app);
});
