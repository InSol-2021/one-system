import assert from 'node:assert/strict';

export async function until(condition) {
  const deadline = Date.now() + 10_000;
  while (!condition()) {
    assert.ok(Date.now() < deadline, `still waiting for ${condition}`);
    await new Promise((resolve) => setTimeout(resolve, 5));
  }
}

/**
 * Let the test decide when the SDK's timers of this length end.
 *
 * @returns Those that are running, from now on: `{ ms, end() }`.
 */
export function controlTimers(t, ms) {
  const timers = [];
  const { setTimeout, clearTimeout } = globalThis;

  t.mock.method(globalThis, 'setTimeout', (callback, delay, ...args) => {
    // Node's fetch() has timers too, and some of them are as long.
    const isOfSdk = new Error().stack.includes('/src/');
    if (delay !== ms || !isOfSdk) return setTimeout(callback, delay, ...args);
    const timer = { ms, end: callback };
    timers.push(timer);
    return timer;
  });
  t.mock.method(globalThis, 'clearTimeout', (timer) => {
    if (!timers.includes(timer)) return clearTimeout(timer);
    timers.splice(timers.indexOf(timer), 1);
  });
  return timers;
}

/**
 * Let the test decide when the SDK's time limits end.
 *
 * @param oldBrowser Without `AbortSignal.timeout()`.
 * @returns Every limit that is set from now on: `{ ms, end() }`.
 */
export function controlTimeLimits(t, { oldBrowser = false } = {}) {
  if (oldBrowser) {
    const { timeout } = AbortSignal;
    AbortSignal.timeout = undefined;
    t.after(() => {
      AbortSignal.timeout = timeout;
    });
    return controlTimers(t, 10_000);
  }

  const limits = [];
  t.mock.method(AbortSignal, 'timeout', (ms) => {
    const controller = new AbortController();
    limits.push({ ms, end: () => controller.abort() });
    return controller.signal;
  });
  return limits;
}
