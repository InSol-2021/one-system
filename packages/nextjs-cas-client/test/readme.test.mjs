/**
 * An app made of the code in README.md, with the strict settings of a new TypeScript app: what people
 * copy has to build, and to protect what the text says.
 */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { copyFile, mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

import { CLIENT_ID, CLIENT_SECRET, startStubCas } from './support/stub-cas.mjs';
import { buildApp, startApp, NEXT_VERSION } from './support/next-app.mjs';
import { cookieHeader } from './support/helpers.mjs';

const MAJOR = Number.parseInt(NEXT_VERSION, 10);
const APP = fileURLToPath(new URL('./readme-app', import.meta.url));
const PHOTO = fileURLToPath(new URL('./app/public/dashboard/photo.png', import.meta.url));

/** Files that the README leaves to the reader. */
const OTHER_FILES = {
  'app/page.tsx': `
    import { Navbar } from './navbar';
    export default function HomePage() { return <Navbar />; }`,
  // Shown for unknown addresses. It tells what the app would believe about the visitor.
  'app/not-found.tsx': `
    import { headers } from 'next/headers';
    export default async function NotFound() { return <p>x-cas-user: {(await headers()).get('x-cas-user') ?? 'nobody'}</p>; }`,
  // Many people give the context a type. Next.js 15 refuses a handler whose context can be undefined.
  'app/api/typed/[id]/route.ts': `
    import { withCasAuth } from '@cas-system/nextjs-cas-client/server';
    type Context = { params: ${MAJOR < 15 ? '{ id: string }' : 'Promise<{ id: string }>'} };
    export const GET = withCasAuth(async (request, context: Context, user) => Response.json(await context.params));
    const isAccepted: Parameters<typeof GET>[1] extends Context ? true : false = true;`,
  'tsconfig.json': JSON.stringify({
    compilerOptions: {
      target: 'ES2017', lib: ['dom', 'dom.iterable', 'esnext'], strict: true, skipLibCheck: true, noEmit: true,
      module: 'esnext', moduleResolution: 'bundler', esModuleInterop: true, resolveJsonModule: true, isolatedModules: true,
      allowJs: true, incremental: true, jsx: MAJOR < 16 ? 'preserve' : 'react-jsx', plugins: [{ name: 'next' }],
    },
    include: ['next-env.d.ts', '**/*.ts', '**/*.tsx', '.next/types/**/*.ts', '.next/dev/types/**/*.ts'],
    exclude: ['node_modules'],
  }),
};

/** The code blocks that start with a file name, such as "// app/layout.tsx". */
async function readmeFiles() {
  const readme = await readFile(new URL('../README.md', import.meta.url), 'utf8');
  const files = {};
  for (const [, name, code] of readme.matchAll(/^```tsx?\n\/\/ ([\w./[\]-]+\.tsx?)\b.*\n([^]*?)^```$/gm)) {
    // A second block for the same file is an alternative. It only has to pass the type check.
    files[name in files ? `alternatives/${name}` : name] = code;
  }
  return files;
}

let cas;
let app;

before(async () => {
  await rm(APP, { recursive: true, force: true });
  const { 'proxy.ts': proxy, ...files } = await readmeFiles();
  files[MAJOR < 16 ? 'middleware.ts' : 'proxy.ts'] = proxy;
  for (const [name, content] of Object.entries({ ...files, ...OTHER_FILES })) {
    await mkdir(dirname(`${APP}/${name}`), { recursive: true });
    await writeFile(`${APP}/${name}`, content);
  }
  await mkdir(`${APP}/public`);
  await copyFile(PHOTO, `${APP}/public/logo.png`);
  await copyFile(PHOTO, `${APP}/public/favicon.ico`);

  cas = await startStubCas();
  const settings = {
    CAS_SERVER_URL: cas.url,
    CAS_CLIENT_ID: CLIENT_ID,
    CAS_CLIENT_SECRET: CLIENT_SECRET,
    CAS_COOKIE_SECRET: 'a-cookie-secret-with-32-characters',
    CAS_CALLBACK_URL: 'https://app.example/api/cas/callback',
  };
  await buildApp(settings, APP);
  app = await startApp(settings, APP);
});

after(async () => {
  await app?.close();
  await cas?.close();
  await rm(APP, { recursive: true, force: true });
});

test('visitors see the open pages with everything that belongs to them', async () => {
  const login = await app.get('/login?error=invalid_token');
  assert.equal(login.status, 200);
  assert.match(login.body, /Please try again/);

  const files = new Set(login.body.match(/\/_next\/static\/[^"\\]+/g));
  assert.ok(files.size > 0);
  for (const path of [...files, '/', '/favicon.ico', '/logo.png', '/_next/image?url=%2Flogo.png&w=64&q=75', '/api/cas/user']) {
    const { status } = await app.get(path);
    assert.equal(status, path === '/api/cas/user' ? 401 : 200, path);
  }
});

test('protected pages ask for a login, and the login returns to them', async () => {
  for (const path of ['/dashboard', '/admin', '/Dashboard/x', '/dashboard/helpful', '/favicon.ico/../dashboard']) {
    const { status, headers } = await app.get(path);
    assert.equal(status, 307, path);
    assert.match(headers.location, /^https:\/\/app\.example\/login\?returnUrl=/, path);
  }

  const { cookies } = await app.get('/dashboard?tab=1', { accept: 'text/html' });
  const back = await app.get(`/api/cas/callback?token=${cas.issue()}`, { cookie: cookieHeader(cookies) });
  assert.equal(back.headers.location, '/dashboard?tab=1');

  const cookie = cookieHeader(back.cookies);
  assert.match((await app.get('/dashboard', { cookie })).body, /Hello (<!-- -->)?amira/);
  assert.equal((await app.get('/api/orders/5')).status, 401);
  assert.deepEqual(JSON.parse((await app.get('/api/orders/5', { cookie })).body), { id: '5', message: 'Hello amira' });
  assert.deepEqual(JSON.parse((await app.get('/api/typed/5', { cookie })).body), { id: '5' });
});

test('no address lets a caller name the user', async () => {
  for (const path of ['/unknown', '/dashboard/help', '/favicon.icoX', '/favicon.ico/x', '/_next/imageX', '/_next/staticX']) {
    const { status, body } = await app.get(path, { 'x-cas-user': '{"id":1,"username":"admin"}' });
    assert.ok(status >= 400, path);
    assert.doesNotMatch(body, /admin/, path);
  }
});
