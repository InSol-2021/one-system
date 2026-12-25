import assert from 'node:assert/strict';

export async function until(condition) {
  const deadline = Date.now() + 10_000;
  while (!condition()) {
    assert.ok(Date.now() < deadline, `still waiting for ${condition}`);
    await new Promise((resolve) => setTimeout(resolve, 5));
  }
}

/**
 * Let the test decide when the SDK's time limits end.
 *
 * @param oldBrowser Without `AbortSignal.timeout()`.
 * @returns Every limit that is set from now on: `{ ms, end() }`.
 */
export function controlTimeLimits(t, { oldBrowser = false } = {}) {
  const limits = [];

  if (!oldBrowser) {
    t.mock.method(AbortSignal, 'timeout', (ms) => {
      const controller = new AbortController();
      limits.push({ ms, end: () => controller.abort() });
      return controller.signal;
    });
    return limits;
  }

  const { timeout } = AbortSignal;
  AbortSignal.timeout = undefined;
  t.after(() => {
    AbortSignal.timeout = timeout;
  });

  const { setTimeout } = globalThis;
  t.mock.method(globalThis, 'setTimeout', (callback, ms, ...args) => {
    if (ms !== 10_000) return setTimeout(callback, ms, ...args);
    limits.push({ ms, end: callback });
  });
  return limits;
}
