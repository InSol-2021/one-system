import { createCallbackHandler } from '@cas-system/nextjs-cas-client/handlers';

export const GET = createCallbackHandler({
  cas: {
    serverUrl: process.env.CAS_SERVER_URL,
    clientId: process.env.CAS_CLIENT_ID,
    clientSecret: process.env.CAS_CLIENT_SECRET,
  },
  afterLoginUrl: '/dashboard',
});
