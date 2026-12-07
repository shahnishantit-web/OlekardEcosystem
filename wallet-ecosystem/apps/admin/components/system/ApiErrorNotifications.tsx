'use client';

import { useEffect, useState } from 'react';
import { API_FAILURE_EVENT, type ApiFailureNotice } from '@/lib/system/api-failure';

export function ApiErrorNotifications() {
  const [notices, setNotices] = useState<ApiFailureNotice[]>([]);

  useEffect(() => {
    const receive = (event: Event) => {
      const notice = (event as CustomEvent<ApiFailureNotice>).detail;
      if (!notice) return;
      setNotices(current => [notice, ...current.filter(item => item.message !== notice.message || item.code !== notice.code)].slice(0, 3));
    };
    window.addEventListener(API_FAILURE_EVENT, receive);
    return () => window.removeEventListener(API_FAILURE_EVENT, receive);
  }, []);

  if (!notices.length) return null;

  return (
    <div className="fixed right-4 top-4 z-[100] flex w-[min(28rem,calc(100vw-2rem))] flex-col gap-3" aria-live="polite">
      {notices.map(notice => (
        <section key={notice.id} role="alert" className="rounded-lg border border-red-200 bg-white p-4 shadow-lg">
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <h2 className="text-sm font-semibold text-red-800">{notice.title}</h2>
              <p className="mt-1 text-sm leading-5 text-slate-700">{notice.message}</p>
            </div>
            <button
              type="button"
              onClick={() => setNotices(current => current.filter(item => item.id !== notice.id))}
              className="rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700"
              aria-label="Dismiss request error"
            >
              <span aria-hidden="true">×</span>
            </button>
          </div>
          {(notice.code || notice.correlationId || notice.details.length > 0) && (
            <div className="mt-3 border-t border-slate-100 pt-2 text-xs text-slate-600">
              {notice.code && <p>Error code: <code className="font-mono">{notice.code}</code></p>}
              {notice.correlationId && <p className="mt-1">Reference: <code className="break-all font-mono">{notice.correlationId}</code></p>}
              {notice.details.length > 0 && (
                <ul className="mt-2 list-inside list-disc space-y-1">
                  {notice.details.map((detail, index) => (
                    <li key={`${detail.field ?? 'request'}-${index}`}>
                      {detail.field ? <><span className="font-medium">{detail.field}:</span> </> : null}{detail.message}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}
        </section>
      ))}
    </div>
  );
}
