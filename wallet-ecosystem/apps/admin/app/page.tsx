import { redirect } from 'next/navigation';
import { cookies } from 'next/headers';
import { readTokenCookie } from '@/lib/auth/token-cookies';

/** Route through the client auth gate so permissions load before dashboard navigation. */
export default function RootPage() {
  const token = readTokenCookie(cookies());
  redirect(token ? '/login?callbackUrl=%2Fdashboard' : '/login');
}
