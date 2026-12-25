/** The stub CAS server also stands for an internal server that only this app may reach. */
const internal = `${process.env.CAS_SERVER_URL}/internal/:path*`;

module.exports = {
  // base-path.test.mjs builds the same app below another path and in two languages.
  ...(process.env.TEST_BASE_PATH && {
    basePath: process.env.TEST_BASE_PATH,
    i18n: { locales: ['en', 'de'], defaultLocale: 'en' },
    distDir: '.next-base',
  }),
  generateBuildId: () => 'test',
  async rewrites() {
    return {
      beforeFiles: [{ source: '/dashboard/before', destination: '/hidden' }],
      afterFiles: [{ source: '/dashboard/after/:path*', destination: internal }],
      fallback: [{ source: '/settings/fallback/:path*', destination: internal }],
    };
  },
};
