import type { CasUser } from '../models/cas-config.model';

/**
 * Read the user from the reply of the backend, which is the user itself, or
 * `{ user }`, or the CAS server's envelope `{ valid: true, user }`.
 *
 * @returns `null` for any other reply. That includes every `valid` except `true`.
 */
export function readUser(reply: unknown): CasUser | null {
  if (!isObject(reply)) return null;
  if ('valid' in reply && reply['valid'] !== true) return null;

  const user = 'user' in reply ? reply['user'] : reply;
  const isUser =
    isObject(user) &&
    (typeof user['id'] === 'number' || isText(user['id'])) &&
    isText(user['username']);

  return isUser ? (user as unknown as CasUser) : null;
}

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function isText(value: unknown): boolean {
  return typeof value === 'string' && value !== '';
}
