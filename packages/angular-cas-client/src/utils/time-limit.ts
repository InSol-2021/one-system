/** How long One System has to answer, in milliseconds. */
const TIME_LIMIT = 10_000;

/** A signal that ends a request without an answer. */
export function timeLimit(): AbortSignal {
  if (AbortSignal.timeout) return AbortSignal.timeout(TIME_LIMIT);

  const controller = new AbortController();
  setTimeout(() => controller.abort(), TIME_LIMIT);
  return controller.signal;
}
