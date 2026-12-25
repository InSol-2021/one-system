import { createCasMiddleware } from '@cas-system/nextjs-cas-client/middleware';

// No matcher: the middleware sees every request, so nothing hides a gap in its own rules.
export default createCasMiddleware({
  protectedPaths: ['/dashboard', '/settings', '/reports', '/members', '/api/private'],
  publicPaths: ['/dashboard/help'],
  loginPath: process.env.TEST_LOGIN_PATH,
});
