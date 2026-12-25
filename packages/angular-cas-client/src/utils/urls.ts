/**
 * Decide whether a request may carry the SSO token.
 *
 * @param requestUrl - URL of the request, absolute or relative.
 * @param allowedUrls - The app's list of URLs. A request is allowed if it has
 *   the same origin (scheme, host and port) as an entry, and the same path or
 *   one below it. Without a list, the page's own origin is allowed.
 * @param baseUrl - The address that the browser adds to relative requests.
 * @param pageOrigin - The origin of the page.
 */
export function mayReceiveToken(
  requestUrl: string,
  allowedUrls: readonly string[] | null,
  baseUrl: string,
  pageOrigin: string,
): boolean {
  const request = parseHttpUrl(requestUrl, baseUrl);
  if (!request) return false;

  if (!allowedUrls?.length) {
    return request.origin === pageOrigin;
  }

  // A path in the list is a path of this app, even if a <base> element sends
  // relative requests to another host.
  const appUrl = pageOrigin + new URL(baseUrl).pathname;
  return allowedUrls.some((allowedUrl) => {
    const allowed = parseHttpUrl(allowedUrl, appUrl);
    return (
      request.origin === allowed?.origin &&
      isSamePathOrBelow(request.pathname, allowed.pathname)
    );
  });
}

/**
 * The part of a return URL that the router can go to: its path, query and hash.
 *
 * @param returnUrl - The page that asked for the login.
 * @param origin - The origin of this app.
 * @returns `/` if the URL is not a page of this app.
 */
export function toLocalPath(returnUrl: string, origin: string): string {
  const url = parseHttpUrl(returnUrl, origin);
  const isLocal =
    url?.origin === origin &&
    // As a link of its own, `//host` leads to another host.
    !url.pathname.startsWith('//') &&
    // Browsers drop some control characters, which can turn a path into `//host`.
    !/\p{Cc}/u.test(returnUrl);

  return isLocal ? url.pathname + url.search + url.hash : '/';
}

function parseHttpUrl(url: string, base: string): URL | null {
  try {
    const parsed = new URL(url, base);
    return /^https?:$/.test(parsed.protocol) ? parsed : null;
  } catch {
    return null;
  }
}

/** `/api` covers `/api` and `/api/users`, but not `/apiary`. */
function isSamePathOrBelow(path: string, parent: string): boolean {
  return `${path}/`.startsWith(`${parent.replace(/\/+$/, '')}/`);
}
