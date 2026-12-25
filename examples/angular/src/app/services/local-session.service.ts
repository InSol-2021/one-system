import { Injectable } from '@angular/core';
import { CasAuthService, CasUser } from '@cas-system/angular-cas-client';

/**
 * Bridges LOCAL username/password login into the app's OWN session — the very
 * same browser session the CAS SDK uses.
 *
 * The SDK persists its user in `sessionStorage` under `cas_user`, and
 * `CasAuthService.checkAuth()` re-hydrates its reactive `user$` /
 * `isAuthenticated$` streams from that key. So to make a local login
 * indistinguishable to the rest of the app (nav bar, /profile guard, home
 * page), we write that same key and then ask `CasAuthService` to re-read it.
 *
 * This keeps the SDK's public API untouched: we only use its documented
 * `checkAuth()` entry point plus the storage key it already owns.
 */
const USER_STORAGE_KEY = 'cas_user';

@Injectable({ providedIn: 'root' })
export class LocalSessionService {
  constructor(private readonly auth: CasAuthService) {}

  /**
   * Establish the app's own session for a locally-authenticated user.
   * Mirrors the SDK's storage shape so every CAS-driven view "just works".
   */
  signInLocal(user: CasUser): void {
    sessionStorage.setItem(USER_STORAGE_KEY, JSON.stringify(user));

    // Mark this session as locally-originated, for the label in the UI and
    // for logout.
    sessionStorage.setItem('app_local_session', 'true');

    // Re-hydrate the SDK's reactive streams from what we just stored.
    this.auth.checkAuth();
  }

  /** True when the current session came from local username/password login. */
  isLocalSession(): boolean {
    return sessionStorage.getItem('app_local_session') === 'true';
  }

  /** Clear the app's own session for a local user, without a page load. */
  signOutLocal(): void {
    sessionStorage.removeItem(USER_STORAGE_KEY);
    sessionStorage.removeItem('app_local_session');
    sessionStorage.removeItem('cas_return_url');
    this.auth.checkAuth();
  }
}
