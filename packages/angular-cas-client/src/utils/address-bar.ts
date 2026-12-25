/** The token in the address bar. `null` without one, and on a server. */
export function readTokenFromUrl(): string | null {
  if (typeof window === 'undefined') return null;
  return new URLSearchParams(window.location.search).get('token');
}

/** Take this token out of the address bar and the session history. */
export function removeTokenFromUrl(token: string): void {
  if (readTokenFromUrl() !== token) return;

  try {
    // The router keeps its own data in history.state, so pass it on.
    window.history.replaceState(window.history.state, '', withoutToken(window.location.href));
  } catch {
    // Browsers refuse this in a sandboxed frame. The sign-in still works there.
  }
}

/** The address without its `token` parameter. All other characters stay as they are. */
function withoutToken(address: string): string {
  const [, path, query = '', hash = ''] = /^([^?#]*)(\?[^#]*)?(#.*)?$/.exec(address)!;
  const otherParams = query
    .slice(1)
    .split('&')
    .filter((param) => !new URLSearchParams(param).has('token'))
    .join('&');

  return path + (otherParams && `?${otherParams}`) + hash;
}
