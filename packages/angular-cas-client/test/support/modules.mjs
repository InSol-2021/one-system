/** Lets Node import the SDK's sources, which name each other without an extension. */
import { registerHooks } from 'node:module';

registerHooks({
  resolve(specifier, context, nextResolve) {
    const isSource = /\/src\/.*\.ts$/.test(context.parentURL) && specifier.startsWith('.');
    return nextResolve(isSource ? `${specifier}.ts` : specifier, context);
  },
});
