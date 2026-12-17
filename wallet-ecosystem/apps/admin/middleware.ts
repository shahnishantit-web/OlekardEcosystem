import { isUnsupportedBrowser, unsupportedBrowserHtml } from '@/lib/system/browser-support';
import { verifyMaintenanceToken } from '@/lib/system/maintenance-token';
import { NextRequest, NextResponse } from 'next/server';
import { readTokenCookie } from '@/lib/auth/token-cookies';
const AUTH_ROUTES = /^\/(auth|login|forgot-password|reset-password|verify-email|account-locked|account-disabled|api\/auth)/;
export async function middleware(request: NextRequest): Promise<NextResponse> {
    const token = readTokenCookie(request.cookies);
    const pathname = request.nextUrl.pathname;
    const isAuthRoute = AUTH_ROUTES.test(pathname);
    // Legacy engines must never receive hydration scripts.
    if (pathname === '/unsupported-browser' || isUnsupportedBrowser(request.headers.get('user-agent') ?? '')) {
        return new NextResponse(unsupportedBrowserHtml(), { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff', 'Content-Security-Policy': "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'" } });
    }
    const statusRoutes = ['/401', '/429', '/503', '/504', '/offline', '/maintenance'];
    const bypassEntry = pathname === '/api/system/maintenance-bypass';
    if (process.env.MAINTENANCE_MODE === 'true' && !bypassEntry) {
        const capability = await verifyMaintenanceToken(request.headers.get('X-Maintenance-Bypass') ?? request.cookies.get('maintenance_bypass')?.value, process.env.MAINTENANCE_BYPASS_SECRET);
        if (capability !== null)
            // eslint-disable-next-line no-console -- Server security audit event; excludes credentials and headers.
            console.info(JSON.stringify({ event: 'admin.maintenance.bypass.used', correlation_id: crypto.randomUUID(), actor_type: 'superadmin_capability', expires_at: capability.exp }));
        if (capability === null) {
            if (pathname.startsWith('/api/'))
                return NextResponse.json({ success: false, data: null, error: { code: 'MAINTENANCE_MODE', message: 'The administration service is under maintenance.' } }, { status: 503, headers: { 'Cache-Control': 'no-store' } });
            return NextResponse.rewrite(new URL('/maintenance', request.url), { status: 503, headers: { 'Cache-Control': 'no-store' } });
        }
    }
    // Public status content and capability submission never confer business access.
    if (statusRoutes.includes(pathname) || bypassEntry) {
        if (/^\/(401|429|503|504)$/.test(pathname))
            return NextResponse.rewrite(new URL(pathname, request.url), { status: Number(pathname.slice(1)), headers: { 'Cache-Control': 'no-store' } });
        return NextResponse.next();
    }
    if ((token === undefined || token === '') && !isAuthRoute) {
        const loginUrl = new URL('/login', request.url);
        loginUrl.searchParams.set('callbackUrl', pathname);
        return NextResponse.redirect(loginUrl);
    }
    if (token !== undefined && token !== '' && !isAuthRoute) {
        const apiBase = process.env['NEXT_PUBLIC_API_URL']?.replace(/\/$/, '');
        let contextValid = false;
        if (apiBase !== undefined && apiBase !== '') {
            const controller = new AbortController();
            // Local/POC database-backed identity checks can exceed 3 seconds during cold starts.
            const timeout = setTimeout(() => controller.abort(), 10000);
            try {
                const context = await fetch(`${apiBase}/v1/admin/auth/context`, {
                    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
                    cache: 'no-store', signal: controller.signal,
                });
                contextValid = context.ok;
            } catch {
                contextValid = false;
            } finally {
                clearTimeout(timeout);
            }
        }
        if (!contextValid) {
            if (pathname.startsWith('/api/')) {
                const denied = NextResponse.json({ success: false, error: { code: 'ADMIN_ACCOUNT_REQUIRED', message: 'An active Admin account and session are required.' } }, { status: 403, headers: { 'Cache-Control': 'no-store' } });
                denied.cookies.delete('admin_token');
                return denied;
            }
            const loginUrl = new URL('/login', request.url);
            loginUrl.searchParams.set('callbackUrl', pathname);
            loginUrl.searchParams.set('reason', 'admin-session-required');
            const denied = NextResponse.redirect(loginUrl);
            denied.cookies.delete('admin_token');
            denied.cookies.delete('admin_user');
            denied.cookies.delete('admin_sid');
            return denied;
        }
    }
    // MFA enrollment gate: admin logged in but must complete MFA enrollment before accessing the app.
    const mfaSetup = request.cookies.get('admin_mfa_setup')?.value;
    if (token !== undefined && token !== '' && mfaSetup === 'required' && pathname !== '/mfa-enrollment' && !isAuthRoute) {
        return NextResponse.redirect(new URL('/mfa-enrollment', request.url));
    }
    return NextResponse.next();
}
export const config = {
    // Keep public image assets available before sign-in. This includes the
    // Admin Panel wordmark and Next.js app / Apple icons.
    matcher: ['/((?!_next/static|_next/image|favicon.ico|.*\\.(?:png|jpg|jpeg|gif|svg|webp|ico)$).*)'],
};
