/**
 * Lets Node import the SDK's sources: `./x.js` is ./x.ts or ./x.tsx, as for the
 * TypeScript compiler. An import without an extension fails, because Node could
 * not load the built files with it either.
 *
 * It only touches modules that Tab.load() imports with `?load=<n>`, and passes
 * that on to their own imports. One page load so gets one fresh copy of every
 * SDK module.
 */
import { existsSync, readFileSync } from 'node:fs';
import { createRequire, registerHooks } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);

registerHooks({
  resolve(specifier, context, nextResolve) {
    const { search } = new URL(context.parentURL ?? 'data:');
    if (!search.startsWith('?load=') || !specifier.startsWith('.')) {
      return nextResolve(specifier, context);
    }

    const [source] = ['.ts', '.tsx']
      .map((extension) => specifier.replace(/\.js$/, extension))
      .filter((candidate) => existsSync(fileURLToPath(new URL(candidate, context.parentURL))));
    return nextResolve(`${source ?? specifier}${search}`, context);
  },

  load(url, context, nextLoad) {
    if (!url.includes('.tsx?load=')) return nextLoad(url, context);

    const ts = require('typescript');
    const { outputText } = ts.transpileModule(readFileSync(fileURLToPath(url), 'utf8'), {
      compilerOptions: { target: 'ES2022', module: 'ESNext', jsx: 'react-jsx' },
    });
    return { format: 'module', source: outputText, shortCircuit: true };
  },
});
