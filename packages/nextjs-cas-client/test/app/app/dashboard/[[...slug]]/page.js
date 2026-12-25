import { headers } from 'next/headers';

export const dynamic = 'force-dynamic';

export default async function DashboardPage() {
  return <pre>PROTECTED PAGE {(await headers()).get('x-cas-user')}</pre>;
}
