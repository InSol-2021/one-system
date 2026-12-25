/**
 * Entry point of the Docker image: starts the standalone server, but never with
 * a session cookie secret that others could know.
 */
import { randomBytes } from 'node:crypto';

if (!process.env.CAS_COOKIE_SECRET) {
  process.env.CAS_COOKIE_SECRET = randomBytes(32).toString('base64url');
  console.warn(
    'CAS_COOKIE_SECRET is not set: using a random one. Everybody is signed out when this app restarts.',
  );
}

await import('./server.js');
