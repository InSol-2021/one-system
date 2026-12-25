<script lang="ts">
/**
 * `<CasProtectedView>` — A slot-based component that conditionally renders
 * content based on the user's authentication and role state.
 *
 * - **Default slot** — rendered when the user is authenticated (and has the
 *   required roles, if specified).
 * - **`fallback` slot** — rendered when the user is NOT authenticated or
 *   does not have the required roles. Your backend adds the roles, because the
 *   CAS server sends none.
 * - **`loading` slot** — rendered while an auth operation is in-flight, and
 *   while the browser is on its way to the login page.
 *
 * @example
 * ```vue
 * <CasProtectedView :roles="['admin']" redirect>
 *   <AdminDashboard />
 *
 *   <template #fallback>
 *     <p>You do not have permission to view this page.</p>
 *   </template>
 *
 *   <template #loading>
 *     <p>Checking authentication…</p>
 *   </template>
 * </CasProtectedView>
 * ```
 */
export default {
  name: 'CasProtectedView',
};
</script>

<script setup lang="ts">
import { computed, inject, watch } from 'vue';
import { useCasAuth } from '../composables/useCasAuth';
import { useCasUser } from '../composables/useCasUser';
import { CAS_AUTH_KEY } from '../types';

/**
 * Component props.
 */
const props = withDefaults(
  defineProps<{
    /**
     * Optional roles required to render the default slot.
     * The user must have **all** specified roles.
     */
    roles?: string[];

    /**
     * When `true`, unauthenticated users are automatically redirected to
     * the CAS login page instead of rendering the fallback slot. Not after
     * a sign-out or a failed sign-in on this page: the fallback slot is
     * rendered then.
     *
     * @default false
     */
    redirect?: boolean;
  }>(),
  {
    roles: () => [],
    redirect: false,
  },
);

const { isAuthenticated, isLoading, login } = useCasAuth();
const { hasAllRoles } = useCasUser();
const { client } = inject(CAS_AUTH_KEY)!;
const signOuts = client.countSignOuts();

/** Whether the user meets all role requirements. */
const hasRequiredRoles = computed<boolean>(() => {
  if (props.roles.length === 0) return true;
  return hasAllRoles(props.roles).value;
});

/** Whether the default slot should be rendered. */
const isAuthorized = computed<boolean>(
  () => isAuthenticated.value && hasRequiredRoles.value,
);

/** Whether the browser goes to the login page. A server leaves that to it. */
const isRedirecting = computed<boolean>(
  () =>
    props.redirect &&
    !isLoading.value &&
    !isAuthenticated.value &&
    // `logout()` opens a page of its own.
    client.countSignOuts() === signOuts &&
    !client.isOpenedByCas(),
);

watch(isRedirecting, (isStarting) => isStarting && login(), { immediate: true });
</script>

<template>
  <slot v-if="isLoading || isRedirecting" name="loading">
    <!-- Default loading state (can be overridden) -->
  </slot>
  <slot v-else-if="isAuthorized" />
  <slot v-else name="fallback">
    <!-- Default fallback (can be overridden) -->
  </slot>
</template>
