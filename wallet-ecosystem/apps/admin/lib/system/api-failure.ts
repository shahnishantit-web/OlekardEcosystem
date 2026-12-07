import { isApiError, type ApiErrorDetail } from '@/lib/utils/errors';

export const API_FAILURE_EVENT = 'olekard:api-failure';

export interface ApiFailureNotice {
  id: string;
  title: string;
  message: string;
  code?: string;
  correlationId?: string;
  details: Array<{ field?: string; message: string }>;
}

function safeText(value: unknown, maximum = 500): string | undefined {
  if (typeof value !== 'string') return undefined;
  const normalized = value.trim();
  if (!normalized || normalized.length > maximum) return undefined;
  return normalized;
}

function fallbackMessage(status?: number): { title: string; message: string } {
  if (status === 401) return { title: 'Sign in required', message: 'Your session may have expired. Sign in again to continue.' };
  if (status === 403) return { title: 'Access denied', message: 'You do not have permission to complete this action.' };
  if (status === 404) return { title: 'Not found', message: 'The requested information could not be found. Refresh the page and try again.' };
  if (status === 409) return { title: 'Request conflict', message: 'The information changed before the request completed. Refresh the page and review the latest data.' };
  if (status === 422) return { title: 'Check the information', message: 'Some information needs attention before this request can be completed.' };
  if (status !== undefined && status >= 500) return { title: 'Service error', message: 'The service could not complete this request. Please try again shortly.' };
  if (status !== undefined && status >= 400) return { title: 'Request failed', message: 'The request could not be completed. Review the information and try again.' };
  if (status !== undefined && status >= 200) return { title: 'Unexpected response', message: 'The service returned a response the Admin Portal could not read. Please try again.' };
  return { title: 'Connection problem', message: 'OleKard could not reach the service. Check your connection and try again.' };
}

function readDetails(value: unknown): ApiFailureNotice['details'] {
  if (!Array.isArray(value)) return [];
  return value.slice(0, 8).flatMap((item: ApiErrorDetail | unknown) => {
    if (typeof item !== 'object' || item === null) return [];
    const entry = item as { field?: unknown; message?: unknown };
    const message = safeText(entry.message, 300);
    if (!message) return [];
    const field = safeText(entry.field, 100);
    return [{ ...(field ? { field } : {}), message }];
  });
}

export function createApiFailureNotice(payload: unknown, status?: number, fallback?: string): ApiFailureNotice {
  const apiError = isApiError(payload) ? payload : undefined;
  const nestedError = typeof payload === 'object' && payload !== null && 'error' in payload
    ? (payload as { error?: unknown }).error
    : undefined;
  const defaults = fallbackMessage((apiError || nestedError) && (status === undefined || status < 400) ? 400 : status);
  const nested = typeof nestedError === 'object' && nestedError !== null
    ? nestedError as { code?: unknown; message?: unknown; details?: unknown; trace_id?: unknown }
    : undefined;
  const code = safeText(apiError?.error.code ?? nested?.code, 80) ?? (status !== undefined && status >= 400 ? `HTTP_${status}` : undefined);
  // Do not surface server internals from 5xx responses; they may contain stack
  // traces or infrastructure details. The correlation reference remains useful.
  const message = status !== undefined && status >= 500
    ? defaults.message
    : safeText(apiError?.error.message ?? nested?.message, 500) ?? safeText(fallback, 500) ?? defaults.message;
  const correlationId = safeText(apiError?.correlation_id ?? nested?.trace_id, 100);
  const details = readDetails(apiError?.error.details ?? nested?.details);
  return {
    id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
    title: defaults.title,
    message,
    ...(code ? { code } : {}),
    ...(correlationId ? { correlationId } : {}),
    details,
  };
}

export function reportApiFailure(payload: unknown, status?: number, fallback?: string): void {
  if (typeof window === 'undefined') return;
  const notice = createApiFailureNotice(payload, status, fallback);
  window.dispatchEvent(new CustomEvent<ApiFailureNotice>(API_FAILURE_EVENT, { detail: notice }));
}
