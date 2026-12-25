/** Builds and starts a small Next.js app, by default the one in test/app, which uses the SDK like a customer would. */

import { spawn } from 'node:child_process';
import { rm } from 'node:fs/promises';
import http from 'node:http';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const NEXT = require.resolve('next/dist/bin/next');
export const NEXT_VERSION = require('next/package.json').version;
const APP = fileURLToPath(new URL('../app', import.meta.url));

function runNext(args, env) {
  const { PATH, HOME, TMPDIR } = process.env;
  const child = spawn(process.execPath, [NEXT, ...args], {
    env: { PATH, HOME, TMPDIR, NEXT_TELEMETRY_DISABLED: '1', ...env },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  const run = { child, output: '' };
  for (const stream of [child.stdout, child.stderr]) {
    stream.setEncoding('utf8').on('data', (text) => (run.output += text));
  }
  run.exited = new Promise((resolve) => child.once('exit', resolve));
  return run;
}

export async function buildApp(env, app = APP) {
  // next build keeps the optimized images of earlier runs.
  await rm(`${app}/.next/cache/images`, { recursive: true, force: true });
  const run = runNext(['build', app], env);
  if ((await run.exited) !== 0) throw new Error(`next build failed:\n${run.output}`);
}

export async function startApp(env, app = APP) {
  const run = runNext(['start', app, '-H', '127.0.0.1', '-p', '0'], env);
  const failed = run.exited.then(() => {
    throw new Error(`next start stopped:\n${run.output}`);
  });
  const port = await Promise.race([
    failed,
    new Promise((resolve) => {
      const look = () => {
        const found = /Local:\s+http:\/\/[^:\s]+:(\d+)/.exec(run.output);
        if (found && run.output.includes('Ready')) resolve(Number(found[1]));
        else setTimeout(look, 50);
      };
      look();
    }),
  ]);
  failed.catch(() => {});

  return {
    port,
    log: () => run.output,
    get: (path, headers) => send(port, 'GET', path, headers),
    post: (path, headers) => send(port, 'POST', path, headers),
    async close() {
      run.child.kill();
      await run.exited;
    },
  };
}

/** Plain http instead of fetch: the path goes out exactly as given, and redirects are not followed. */
function send(port, method, path, headers = {}) {
  return new Promise((resolve, reject) => {
    const request = http.request({ host: '127.0.0.1', port, method, path, headers }, async (response) => {
      let body = '';
      for await (const chunk of response.setEncoding('utf8')) body += chunk;
      resolve({
        status: response.statusCode,
        headers: response.headers,
        body,
        cookies: parseCookies(response.headers['set-cookie']),
      });
    });
    request.on('error', reject).end();
  });
}

/** { name: { value, attributes } }, with the attribute names in lower case. */
function parseCookies(lines = []) {
  return Object.fromEntries(
    lines.map((line) => {
      const [pair, ...attributes] = line.split(/;\s*/);
      const [name, value] = pair.split(/=(.*)/s);
      return [
        name,
        {
          value: decodeURIComponent(value),
          attributes: Object.fromEntries(
            attributes.map((attribute) => {
              const [key, setting = true] = attribute.split('=');
              return [key.toLowerCase(), setting];
            }),
          ),
        },
      ];
    }),
  );
}
