import type { AuthenticatedApiClient } from '@/lib/api/authenticated-client';
export interface Template {
    id: string;
    key: string;
    category: string;
    language: string | null;
    revision: number;
    subject_template: string;
    body_template: string;
    supported_channels: string[];
    variables: string[] | Record<string, unknown>;
    active: boolean;
}
export interface Delivery {
    id: string;
    notification_id?: string | null;
    recipient: string;
    channel: string;
    event: string;
    correlation_id: string | null;
    status: string;
    timestamp: string;
    attempt_count: number;
    last_attempt_at: string | null;
    provider_reference?: string | null;
    subject?: string | null;
    body?: string | null;
    content_redacted?: boolean;
    poc_preview?: boolean;
    message_preview_label?: string | null;
    poc_preview_expires_at?: string | null;
    poc_preview_expired?: boolean;
    error_code: string | null;
    error_message: string | null;
}
export interface Rule {
    template_id: string;
    event: string;
    channel: string;
    enabled: boolean;
    mandatory: boolean;
    revision: number;
}
export interface Page<T> {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        total: number;
    };
}
export interface MailpitMessageSummary {
    id: string;
    from: string | null;
    to: string[];
    subject: string;
    created_at: string | null;
    size: number;
    snippet: string;
}
export interface MailpitMessage extends MailpitMessageSummary {
    message_id: string | null;
    cc: string[];
    bcc: string[];
    text: string | null;
    html: string | null;
    attachments: unknown[];
}
export class NotificationsApi {
    constructor(private client: AuthenticatedApiClient) { }
    async templates() { return (await this.client.get<Template[]>('/v1/admin/notifications/templates')).data; }
    async edit(t: Template) { return (await this.client.patch<Template>('/v1/admin/notifications/templates', { id: t.id, revision: t.revision, subject_template: t.subject_template, body_template: t.body_template, language: t.language })).data; }
    async preview(t: Template, variables: Record<string, string>) { return (await this.client.post<{
        subject: string;
        body: string;
    }>('/v1/admin/notifications/templates/preview', { subject_template: t.subject_template, body_template: t.body_template, variables })).data; }
    async test(t: Template, variables: Record<string, string>, request_id: string) { return this.client.post('/v1/admin/notifications/templates/test', { id: t.id, variables, request_id }); }
    async log(query: URLSearchParams) { return await this.client.get<Delivery[]>('/v1/admin/notifications/log?' + query) as unknown as Page<Delivery>; }
    async mailpitMessages(query: URLSearchParams) { return await this.client.get<MailpitMessageSummary[]>('/v1/admin/notifications/mailpit?' + query, { domainErrorCodes: ['MAILPIT_UNAVAILABLE'] }) as unknown as Page<MailpitMessageSummary>; }
    async mailpitMessage(id: string) { return (await this.client.get<MailpitMessage>('/v1/admin/notifications/mailpit/' + encodeURIComponent(id), { domainErrorCodes: ['MAILPIT_UNAVAILABLE'] })).data; }
    async retry(id: string) { return this.client.post('/v1/admin/notifications/retry/' + encodeURIComponent(id), {}); }
    async rules() { return (await this.client.get<Rule[]>('/v1/admin/notifications/rules')).data; }
    async updateRule(r: Rule) { return this.client.patch('/v1/admin/notifications/rules', { template_id: r.template_id, channel: r.channel, enabled: !r.enabled, revision: r.revision }); }
}
export { errorMessage } from '../security/api';
