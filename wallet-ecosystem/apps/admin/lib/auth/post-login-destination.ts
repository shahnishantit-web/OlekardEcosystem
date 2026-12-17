/** Root is a public redirect shim; send authenticated users directly to the dashboard. */
export function resolvePostLoginDestination(rawCallback: string | null): string {
  if (rawCallback === null || rawCallback === '' || rawCallback === '/') {
    return '/dashboard';
  }

  return rawCallback.startsWith('/')
    && !rawCallback.startsWith('//')
    && !rawCallback.startsWith('/\\')
    ? rawCallback
    : '/dashboard';
}
