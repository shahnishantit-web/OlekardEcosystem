import { throwForSystemStatus } from '@/lib/system/http-status';
import { generateCorrelationId } from '@/lib/utils/correlation';
import { isApiError, type ApiError } from '@/lib/utils/errors';
import { reportApiFailure } from '@/lib/system/api-failure';
import { normalizePaginationQuery } from '@/lib/api/pagination';
export interface ApiResponse<T> {
    success: true;
    data: T;
    error: null;
    correlation_id: string;
    meta: Record<string, unknown> | null;
}
export type ApiResult<T> = ApiResponse<T> | ApiError;
interface RequestOptions {
    idempotencyKey?: string;
    signal?: AbortSignal;
}
export class ApiClient {
    private readonly baseUrl: string | undefined;
    constructor(baseUrl: string | undefined = process.env.NEXT_PUBLIC_API_URL) {
        this.baseUrl = baseUrl?.replace(/\/$/, '');
    }
    private buildHeaders(options: RequestOptions = {}): Headers {
        const headers = new Headers({
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Correlation-ID': generateCorrelationId(),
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
        throwForSystemStatus(response);
        let json: ApiResult<T>;
        try {
            json = await response.json();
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
    async get<T>(path: string, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('GET', path, undefined, options);
    }
    async post<T>(path: string, body: unknown, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('POST', path, body, options);
    }
    async patch<T>(path: string, body: unknown, options?: RequestOptions): Promise<ApiResponse<T>> {
        return this.request<T>('PATCH', path, body, options);
    }
    async delete(path: string, options?: RequestOptions): Promise<void> {
        await this.request<null>('DELETE', path, undefined, options);
    }
}
export const apiClient = new ApiClient();
