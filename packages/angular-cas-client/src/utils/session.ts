import type { CasConfig, CasUser } from '../models/cas-config.model';
import { readUser } from './read-user';

/** Key of the token in `sessionStorage`. Only written when `persistToken` is on. */
const TOKEN_STORAGE_KEY = 'cas_token';

/** Key of the serialised `CasUser` in `sessionStorage`. */
const USER_STORAGE_KEY = 'cas_user';

/** Key of the page that asked for the login in `sessionStorage`. */
const RETURN_URL_STORAGE_KEY = 'cas_return_url';

/**
 * The signed-in user and the token of the sign-in.
 *
 * The user is kept in `sessionStorage` and the token in memory, see
 * `persistUser` and `persistToken` in {@link CasConfig}.
 */
export class CasSession {
  private readonly persistUser: boolean;
  private readonly persistToken: boolean;

  /** The user, when `sessionStorage` does not hold it. */
  private user: CasUser | null = null;

  /** Token of the sign-in that happened on this page. */
  private token: string | null = null;

  /** How often {@link clear} has run, so that a validation can notice it. */
  signOuts = 0;

  /**
   * Deletes what the configuration does not allow in `sessionStorage`, such as
   * the token that version 1.0 of this SDK stored there.
   */
  constructor(config: Pick<CasConfig, 'persistUser' | 'persistToken'>) {
    this.persistUser = config.persistUser ?? true;
    this.persistToken = config.persistToken ?? false;

    if (!this.persistToken) deleteStorage(TOKEN_STORAGE_KEY);
    if (!this.persistUser) deleteStorage(USER_STORAGE_KEY);
  }

  start(user: CasUser, token: string): void {
    const isStored =
      this.persistUser && writeStorage(USER_STORAGE_KEY, JSON.stringify(user));
    this.user = isStored ? null : user;

    this.token = token;
    if (this.persistToken) writeStorage(TOKEN_STORAGE_KEY, token);
  }

  getUser(): CasUser | null {
    if (this.user || !this.persistUser) return this.user;

    try {
      return readUser(JSON.parse(readStorage(USER_STORAGE_KEY) ?? 'null'));
    } catch {
      return null;
    }
  }

  getToken(): string | null {
    return this.token ?? (this.persistToken ? readStorage(TOKEN_STORAGE_KEY) : null);
  }

  clear(): void {
    this.signOuts += 1;
    this.user = null;
    this.token = null;
    deleteStorage(USER_STORAGE_KEY);
    deleteStorage(TOKEN_STORAGE_KEY);
    deleteStorage(RETURN_URL_STORAGE_KEY);
  }
}

/** Remember the page to open after the login. */
export function rememberReturnUrl(returnUrl: string): void {
  writeStorage(RETURN_URL_STORAGE_KEY, returnUrl);
}

/** The page to open after the login. It is forgotten when it has been read. */
export function takeReturnUrl(): string | null {
  const returnUrl = readStorage(RETURN_URL_STORAGE_KEY);
  deleteStorage(RETURN_URL_STORAGE_KEY);
  return returnUrl;
}

// There is no window on a server, and its sessionStorage throws when the
// browser blocks it, for example in a frame without third-party storage.

function readStorage(key: string): string | null {
  try {
    return window.sessionStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeStorage(key: string, value: string): boolean {
  try {
    window.sessionStorage.setItem(key, value);
    return true;
  } catch {
    return false;
  }
}

function deleteStorage(key: string): void {
  try {
    window.sessionStorage.removeItem(key);
  } catch {
    // Nothing is stored then.
  }
}
