/**
 * Lets Node import the SDK's sources the way Vite does: relative imports
 * without an extension, and .vue components. Node 22.18 and later run the
 * TypeScript in them as is.
 *
 * It only touches modules that Tab.load() imports with `?load=<n>`, and passes
 * that on to their own imports. One page load so gets one fresh copy of every
 * SDK module.
 */
import { readFileSync } from 'node:fs';
import { registerHooks } from 'node:module';
import { extname } from 'node:path';

import { compileScript, parse } from 'vue/compiler-sfc';

registerHooks({
  resolve(specifier, context, nextResolve) {
    const { search } = new URL(context.parentURL ?? 'data:');
    if (!search.startsWith('?load=') || !specifier.startsWith('.')) {
      return nextResolve(specifier, context);
    }
    const file = extname(specifier) === '.vue' ? specifier : `${specifier}.ts`;
    return nextResolve(`${file}${search}`, context);
  },

  load(url, context, nextLoad) {
    const { pathname } = new URL(url);
    if (extname(pathname) !== '.vue') return nextLoad(url, context);

    const { descriptor } = parse(readFileSync(new URL(url), 'utf8'));
    const { content } = compileScript(descriptor, { id: 'test', inlineTemplate: true });
    return { format: 'module-typescript', source: content, shortCircuit: true };
  },
});
