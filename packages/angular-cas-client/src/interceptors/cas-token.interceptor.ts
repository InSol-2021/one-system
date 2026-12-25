import { Inject, Injectable, Optional } from '@angular/core';
import {
  HttpEvent,
  HttpHandler,
  HttpInterceptor,
  HttpRequest,
} from '@angular/common/http';
import { Observable } from 'rxjs';
import { InjectionToken } from '@angular/core';

import { CasClientService } from '../services/cas-client.service';
import { mayReceiveToken } from '../utils/urls';

/**
 * Optional injection token to supply the URLs that the interceptor should
 * attach the `Authorization` header to.
 *
 * When **not** provided only requests to the page's own origin receive the
 * header (if a token exists). When provided only requests to the listed URLs
 * receive it, so include `'/'` or a path of your app if it needs the header too.
 *
 * Each entry is a path or an absolute URL. A request matches it if the scheme,
 * host and port are the same, and the path is the same or below it: `/api`
 * covers `/api/users`, but not `/apiary`.
 *
 * @example
 * ```typescript
 * providers: [
 *   { provide: CAS_INTERCEPT_URLS, useValue: ['/api/', 'https://backend.example.com'] },
 * ]
 * ```
 */
export const CAS_INTERCEPT_URLS = new InjectionToken<string[]>(
  'CAS_INTERCEPT_URLS',
);

/**
 * HTTP interceptor that automatically attaches the CAS JWT token as a
 * `Bearer` token on outgoing HTTP requests.
 *
 * ### How it works
 *
 * 1. Reads the JWT via {@link CasClientService.getToken}. After a page reload
 *    there is none, unless `persistToken` is on.
 * 2. If a token exists and the request goes to the page's own origin, or to one
 *    of the {@link CAS_INTERCEPT_URLS} if you provide them, it clones the
 *    request with an `Authorization: Bearer <token>` header.
 * 3. Otherwise the request passes through untouched.
 *
 * It judges the URL as it is at this point of the interceptor chain. Register
 * interceptors that change the URL before this one.
 *
 * ### Setup
 *
 * Register the interceptor in your app module (or `CasModule.forRoot`
 * already does this for you):
 *
 * ```typescript
 * { provide: HTTP_INTERCEPTORS, useClass: CasTokenInterceptor, multi: true }
 * ```
 */
@Injectable()
export class CasTokenInterceptor implements HttpInterceptor {
  constructor(
    private readonly casClient: CasClientService,
    @Optional()
    @Inject(CAS_INTERCEPT_URLS)
    private readonly interceptUrls: string[] | null,
  ) {}

  /**
   * Intercept an outgoing HTTP request and optionally attach the
   * `Authorization` header.
   *
   * @param req  - The outgoing `HttpRequest`.
   * @param next - The next handler in the interceptor chain.
   * @returns An `Observable` of the `HttpEvent` stream.
   */
  intercept(
    req: HttpRequest<unknown>,
    next: HttpHandler,
  ): Observable<HttpEvent<unknown>> {
    const token = this.casClient.getToken();

    if (
      !token ||
      !mayReceiveToken(
        req.url,
        this.interceptUrls,
        document.baseURI,
        window.location.origin,
      )
    ) {
      return next.handle(req);
    }

    const authReq = req.clone({
      setHeaders: {
        Authorization: `Bearer ${token}`,
      },
    });

    return next.handle(authReq);
  }
}
