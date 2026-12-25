'use strict';

const util = require('node:util');

/** Collect everything written to the console until the test ends. */
function captureConsole(t) {
  const lines = [];
  for (const level of ['log', 'info', 'warn', 'error']) {
    t.mock.method(console, level, (...args) => lines.push(util.format(...args)));
  }
  return lines;
}

/** Wait until `check` returns something truthy. */
async function until(check) {
  for (let i = 0; i < 250 && !check(); i++) await new Promise((resolve) => setTimeout(resolve, 20));
  if (!check()) throw new Error(`still waiting for ${check}`);
}

/** Move the clock forward until the test ends. */
function travel(t, milliseconds) {
  const realNow = Date.now;
  t.mock.method(Date, 'now', () => realNow.call(Date) + milliseconds);
}

module.exports = { captureConsole, travel, until };
