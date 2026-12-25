/**
 * The SDK in a real Angular: dependency injection, HttpClient and Router, but
 * nothing is rendered.
 *
 * This needs Angular's compiler, which the package does not depend on. Until
 * you install it, `angular` is null and the tests that need it are skipped:
 *
 *   npm install --no-save @angular/compiler-cli@22 typescript@~6.0
 */
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const angular = await loadAngular();

async function loadAngular() {
  const compiler = await import('@angular/compiler-cli').catch(() => null);
  if (!compiler) return null;

  const { default: ts } = await import('typescript');
  serve(compileSdk(compiler, ts));

  // Angular's own packages are compiled the rest of the way when they load.
  await import('@angular/compiler');
  const [core, common, http, router, browser, sdk] = await Promise.all([
    import('@angular/core'),
    import('@angular/common'),
    import('@angular/common/http'),
    import('@angular/router'),
    import('@angular/platform-browser'),
    import('../../src/index'),
  ]);
  return { core, common, http, router, browser, sdk, platform: core.platformCore() };
}

/**
 * The SDK as JavaScript, by the URL that each file would have. Apps compile the
 * SDK's sources themselves, so these are the settings of a new app (`ng new`),
 * and `emitDecoratorMetadata`, which the SDK's own tsconfig.json turns on.
 */
function compileSdk({ createCompilerHost, performCompilation }, ts) {
  const options = {
    target: ts.ScriptTarget.ES2022,
    module: ts.ModuleKind.Preserve,
    experimentalDecorators: true,
    emitDecoratorMetadata: true,
    isolatedModules: true,
    strict: true,
    noImplicitOverride: true,
    noPropertyAccessFromIndexSignature: true,
    noImplicitReturns: true,
    noFallthroughCasesInSwitch: true,
    skipLibCheck: true,
    types: [],
    strictInjectionParameters: true,
    strictInputAccessModifiers: true,
    strictTemplates: true,
  };
  const files = new Map();
  const host = createCompilerHost({ options });
  host.writeFile = (file, text) => files.set(pathToFileURL(file).href, text);

  const index = fileURLToPath(new URL('../../src/index.ts', import.meta.url));
  const { diagnostics } = performCompilation({ rootNames: [index], options, host });
  assert.deepEqual(diagnostics.map(({ messageText }) => messageText), []);
  return files;
}

/** Let Node import the compiled files, by names without an extension. */
function serve(files) {
  registerHooks({
    resolve(specifier, context, nextResolve) {
      const url = specifier.startsWith('.') && new URL(`${specifier}.js`, context.parentURL).href;
      return files.has(url) ? { url, shortCircuit: true } : nextResolve(specifier, context);
    },
    load(url, context, nextLoad) {
      return files.has(url)
        ? { format: 'module', source: files.get(url), shortCircuit: true }
        : nextLoad(url, context);
    },
  });
}

/**
 * Start an app with the SDK on the page that is open in the tab.
 *
 * @param routes Routes of the app.
 * @param httpBackend Replaces the network, if given.
 * @returns A function that returns the app's instance of a class.
 */
export function startApp({ config, interceptUrls, routes = [], httpBackend }) {
  const { core, common, http, router, browser, sdk, platform } = angular;
  // Angular 18 and 19 have it under another name.
  const provideZoneless =
    core.provideZonelessChangeDetection ?? core.provideExperimentalZonelessChangeDetection;

  /** Angular's own class, except for what it asks the DOM. */
  class TabLocation extends common.BrowserPlatformLocation {
    getBaseHrefFromDOM = () => '/';
    onHashChange = () => () => {};
    onPopState(listener) {
      window.addEventListener('popstate', listener);
      return () => window.removeEventListener('popstate', listener);
    }
  }

  const AppModule = core.NgModule({
    imports: [browser.BrowserModule, sdk.CasModule.forRoot(config, interceptUrls)],
    providers: [
      http.provideHttpClient(http.withFetch(), http.withInterceptorsFromDi()),
      httpBackend ? [{ provide: http.HttpBackend, useValue: httpBackend }] : [],
      router.provideRouter(routes),
      { provide: common.PlatformLocation, useFactory: () => new TabLocation() },
      { provide: common.DOCUMENT, useFactory: () => document },
      provideZoneless(),
    ],
  })(class {});

  const { injector } = core.createNgModule(AppModule, platform.injector);
  return (token) => injector.get(token);
}
