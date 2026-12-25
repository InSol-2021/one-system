import { Component, OnDestroy, OnInit, signal } from '@angular/core';
import { Router } from '@angular/router';
import { CommonModule } from '@angular/common';
import { Subscription } from 'rxjs';

import { CasAuthService } from '../services/cas-auth.service';
import { readTokenFromUrl, removeTokenFromUrl } from '../utils/address-bar';
import { takeReturnUrl } from '../utils/session';
import { toLocalPath } from '../utils/urls';

/**
 * Standalone callback component that processes the CAS SSO redirect.
 *
 * ### What it does
 *
 * 1. Takes the `?token=…` query parameter out of the URL.
 * 2. Validates the token via the backend.
 * 3. On success, navigates to the stored return URL. It goes to `'/'` if there
 *    is none or if it is not a page of this app.
 * 4. On failure, shows a message and navigates to `'/login'` after three seconds.
 *
 * Without a token, as after Back or a reload, it goes on with the user who is
 * signed in. On a server it does nothing, because the browser handles the token.
 *
 * ### Route setup
 *
 * ```typescript
 * { path: 'cas/callback', component: CasCallbackComponent }
 * ```
 *
 * The component is **standalone** so it can be used without importing
 * `CasModule`, but it is also exported by `CasModule` for convenience.
 */
@Component({
  selector: 'cas-callback',
  standalone: true,
  imports: [CommonModule],
  template: `
    <div class="cas-callback" *ngIf="isLoading">
      <div class="cas-callback__spinner"></div>
      <p class="cas-callback__text">Authenticating…</p>
    </div>
    <div class="cas-callback" *ngIf="error">
      <p class="cas-callback__error">{{ error }}</p>
    </div>
  `,
  styles: [
    `
      .cas-callback {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 60vh;
        font-family: sans-serif;
        color: #333;
      }
      .cas-callback__spinner {
        width: 40px;
        height: 40px;
        border: 4px solid #e0e0e0;
        border-top-color: #3b82f6;
        border-radius: 50%;
        animation: cas-spin 0.8s linear infinite;
      }
      @keyframes cas-spin {
        to {
          transform: rotate(360deg);
        }
      }
      .cas-callback__text {
        margin-top: 16px;
        font-size: 1rem;
      }
      .cas-callback__error {
        color: #dc2626;
        font-size: 1rem;
      }
    `,
  ],
})
export class CasCallbackComponent implements OnInit, OnDestroy {
  // Signals, because new Angular versions do not draw a component again when a
  // plain property changes.
  private readonly loading = signal(true);
  private readonly message = signal<string | null>(null);

  /** Whether the callback flow is still in progress. */
  get isLoading(): boolean {
    return this.loading();
  }
  set isLoading(value: boolean) {
    this.loading.set(value);
  }

  /** Error message displayed when the callback fails. */
  get error(): string | null {
    return this.message();
  }
  set error(value: string | null) {
    this.message.set(value);
  }

  /** Ends when the user leaves this page. */
  private readonly visit = new Subscription();

  constructor(
    private readonly casAuth: CasAuthService,
    private readonly router: Router,
  ) {}

  /** @internal */
  ngOnInit(): void {
    if (typeof window === 'undefined') return;

    const token = readTokenFromUrl();
    const result = this.casAuth.handleCallback();

    // The address bar is clean now, but the router still has its copy of the
    // address. It writes that back when it cannot go to the next page, for
    // example because a guard refuses it.
    if (token) {
      this.visit.add(this.router.events.subscribe(() => removeTokenFromUrl(token)));
    }

    result.subscribe({
      next: (user) => {
        if (user) {
          this.isLoading = false;
          // Navigate to the originally-requested URL, or fall back to root.
          this.goOn(toLocalPath(takeReturnUrl() ?? '/', window.location.origin));
        } else {
          this.fail('Authentication failed. Please try again.');
        }
      },
      error: (error: unknown) => {
        // A mistake in the configuration, which the developer has to see.
        if (error instanceof Error) {
          console.error(error.message);
        }
        this.fail('An unexpected error occurred during authentication.');
      },
    });
  }

  /** @internal */
  ngOnDestroy(): void {
    this.visit.unsubscribe();
  }

  private fail(message: string): void {
    this.isLoading = false;
    this.error = message;

    setTimeout(() => this.goOn('/login'), 3000);
  }

  /** Open the page in place of this one, unless the user has left already. */
  private goOn(url: string): void {
    if (!this.visit.closed) this.router.navigateByUrl(url, { replaceUrl: true });
  }
}
