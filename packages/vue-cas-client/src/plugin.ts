import { reactive } from 'vue';
import type { App, Plugin } from 'vue';
import { CasClient, connectRouter } from './cas-client';
import { useCasAuth } from './composables/useCasAuth';
import type { CasAuthState, CasPluginOptions } from './types';
import { CAS_AUTH_KEY } from './types';

/**
 * Vue 3 plugin that installs the CAS authentication layer.
 *
 * Usage:
 * ```ts
 * import { createApp } from 'vue';
 * import { CasPlugin } from '@cas-system/vue-cas-client';
 *
 * const app = createApp(App);
 *
 * app.use(CasPlugin, {
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://my-app.com/auth/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * });
 *
 * app.mount('#app');
 * ```
 *
 * After installation every descendant component can use `useCasAuth()` or
 * `useCasUser()` composables to access the reactive auth state.
 */
export const CasPlugin: Plugin<[CasPluginOptions]> = {
  install(app: App, options: CasPluginOptions) {
    // -- Validate required options ----------------------------------------
    if (!options?.serverUrl || !options?.clientId) {
      throw new Error(
        '[vue-cas-client] CasPlugin requires at least "serverUrl" and "clientId" in the options.',
      );
    }

    // -- Create client & reactive state -----------------------------------
    const client = new CasClient(options);

    const state = reactive<CasAuthState>({
      user: client.getUser(),
      isAuthenticated: client.isAuthenticated(),
      isLoading: false,
      error: null,
    });

    // -- Provide context to component tree --------------------------------
    app.provide(CAS_AUTH_KEY, { client, state });

    if (typeof window === 'undefined') return;

    // -- Keep the token out of the URL ------------------------------------
    connectRouterOf(app);

    // -- Auto-handle callback ---------------------------------------------
    if (options.autoHandleCallback !== false && client.readCallbackToken()) {
      const { handleCallback } = app.runWithContext(useCasAuth);
      handleCallback().catch(() => {
        // `error` in the state tells the app.
      });
    }
  },
};

/**
 * Connect the app's vue-router, now or as soon as `app.use(router)` sets
 * `$router`. The router starts its first navigation after that.
 */
function connectRouterOf(app: App): void {
  const { globalProperties } = app.config;
  if (globalProperties.$router) return connectRouter(globalProperties.$router);

  const property = { configurable: true, enumerable: true };
  Object.defineProperty(globalProperties, '$router', {
    ...property,
    set(value) {
      Object.defineProperty(globalProperties, '$router', { ...property, value, writable: true });
      connectRouter(value);
    },
  });
}
