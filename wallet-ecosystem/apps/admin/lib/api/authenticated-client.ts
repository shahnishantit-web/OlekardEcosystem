import { throwForSystemStatus } from '@/lib/system/http-status';
import { generateCorrelationId } from '@/lib/utils/correlation';
import { isApiError } from '@/lib/utils/errors';
import type { ApiError } from '@/lib/utils/errors';
import { reportApiFailure } from '@/lib/system/api-failure';
import type { ApiResponse } from '@/lib/api/client';
import { normalizePaginationQuery } from '@/lib/api/pagination';
interface RequestOptions {
    idempotencyKey?: string;
    signal?: AbortSignal;
    body?: unknown;
    /** Explicit domain failures rendered by the caller; other 503s remain global. */
    domainErrorCodes?: readonly string[];
}
/** Called when the API returns 401 so the auth context can sign the user out. */
type OnUnauthorized = () => void;
export class AuthenticatedApiClient {
    private readonly baseUrl: string | undefined;
    private readonly accessToken: string;
    private readonly onUnauthorized: OnUnauthorized | undefined;
    constructor(accessToken: string, baseUrl?: string, onUnauthorized?: OnUnauthorized) {
        this.baseUrl = (baseUrl ?? process.env['NEXT_PUBLIC_API_URL'])?.replace(/\/$/, '');
        this.accessToken = accessToken;
        this.onUnauthorized = onUnauthorized;
    }
    private buildHeaders(options: RequestOptions = {}): Headers {
        const headers = new Headers({
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Correlation-ID': generateCorrelationId(),
            Authorization: `Bearer ${this.accessToken}`,
        });
        if (options.idempotencyKey !== undefined && options.idempotencyKey !== '') {
            headers.set('Idempotency-Key', options.idempotencyKey);
        }
        return headers;
    }
    private async request<T>(method: string, path: string, body?: unknown, options: RequestOptions = {}): Promise<ApiResponse<T>> {
        if (!this.baseUrl) {
            throw new Error('NEXT_PUBLIC_API_URL is not configured for the Admin Panel.');
        }
        const url = `${this.baseUrl}${normalizePaginationQuery(path)}`;
        let response: Response;
        try {
            response = await fetch(url, {
                method,
                headers: this.buildHeaders(options),
                ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
                ...(options.signal !== undefined ? { signal: options.signal } : {}),
            });
        } catch (cause) {
            if (!(cause instanceof DOMException && cause.name === 'AbortError'))
                reportApiFailure(cause, undefined, 'The request could not reach the OleKard service. Check your connection and try again.');
            throw cause;
        }
        // Trigger sign-out before parsing the body so the auth state is cleared
        // as quickly as possible. The throw below propagates the error to the caller.
        if (response.status === 401) {
            this.onUnauthorized?.();
        }
        if (response.status === 503 && options.domainErrorCodes !== undefined && options.domainErrorCodes.length > 0) {
            // Clone keeps the original body available for normal error processing.
            const domain: unknown = await response.clone().json().catch(() => null);
            if (isApiError(domain) && typeof domain.error?.code === 'string' && options.domainErrorCodes.includes(domain.error.code)) {
                reportApiFailure(domain, response.status);
                throw domain;
            }
        }
        throwForSystemStatus(response);
        let json: ApiResponse<T> | ApiError;
        try {
            json = await response.json() as ApiResponse<T> | ApiError;
        } catch (cause) {
            reportApiFailure(null, response.status, 'The service returned an unreadable response. Please retry.');
            throw cause;
        }
        if (!response.ok || isApiError(json)) {
            reportApiFailure(json, response.status);
            throw json;
        }
        return json as ApiResponse<T>;
    }
    async getBlob(path: string): Promise<Blob> {
        if (!this.baseUrl) {
            throw new Error('NEXT_PUBLIC_API_URL is not configured for the Admin Panel.');
        }
        let response: Response;
        try {
            response = await fetch(this.baseUrl + normalizePaginationQuery(path), { headers: this.buildHeaders() });
        } catch (cause) {
            if (!(cause instanceof DOMException && cause.name === 'AbortError'))
                reportApiFailure(cause, undefined, 'The request could not reach the OleKard service. Check your connection and try again.');
            throw cause;
        }
        if (response.status === 401)
            this.onUnauthorized?.();
        throwForSystemStatus(response);
        if (!response.ok) {
            const payload: unknown = await response.json().catch(() => null);
            reportApiFailure(payload, response.status);
            throw payload;
        }
        return response.blob();
    }
    async get<T>(path: string, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('GET', path, undefined, options);
    }
    async post<T>(path: string, body: unknown, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('POST', path, body, options);
    }
    async put<T>(path: string, body: unknown, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('PUT', path, body, options);
    }
    async patch<T>(path: string, body: unknown, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('PATCH', path, body, options);
    }
    async delete(path: string, options?: RequestOptions): Promise<void> {
        await this.request<null>('DELETE', path, options?.body, options);
    }
}
