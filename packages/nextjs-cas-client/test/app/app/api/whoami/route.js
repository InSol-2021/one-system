import { NextResponse } from 'next/server';

export const dynamic = 'force-dynamic';

/** An open route that trusts the headers the middleware is supposed to control. */
export function GET(request) {
  return NextResponse.json({
    user: request.headers.get('x-cas-user'),
    authenticated: request.headers.get('x-cas-authenticated'),
    other: request.headers.get('x-other'),
  });
}
