/**
 * @module lib/guess-limit
 * @description Stops people from guessing passwords.
 *
 * Counts wrong passwords for 15 minutes: for each account, and for each address,
 * so that nobody can try one password on many accounts. The counts are in memory.
 * If your app runs in several processes, keep them in your database instead.
 */

const WINDOW_MS = 15 * 60 * 1000;
const PER_ACCOUNT = 10;
const PER_ADDRESS = 100; // All password checks of the CAS server come from one address.

const wrongPasswords = new Map<string, number>();

function limits(username: string, address: string): Array<[key: string, max: number]> {
  return [
    // Unknown names count too. Otherwise the reply tells who has an account.
    [`account ${username.toLowerCase().slice(0, 100)}`, PER_ACCOUNT],
    [`address ${address.slice(0, 100)}`, PER_ADDRESS],
  ];
}

/** Ask this before each password check. */
export function tooManyWrong(username: string, address: string): boolean {
  return limits(username, address).some(([key, max]) => (wrongPasswords.get(key) ?? 0) >= max);
}

/** Call this after each wrong password. */
export function countWrong(username: string, address: string): void {
  for (const [key] of limits(username, address)) {
    if (!wrongPasswords.has(key)) {
      setTimeout(() => wrongPasswords.delete(key), WINDOW_MS).unref();
    }
    wrongPasswords.set(key, (wrongPasswords.get(key) ?? 0) + 1);
  }
}
