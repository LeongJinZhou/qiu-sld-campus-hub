import { HttpResponseError, XhrHttpClient, type HttpRequestConfig, type HttpResponse } from '@inertiajs/core';
import { BUSY_WAITS_MS, nextBusyStep, pause } from './busy';

/**
 * Inertia's own HTTP client, plus: a busy answer from the Plesk gateway is tried again (see ./busy.ts). It needs to
 * know where the browser really ended up (after a redirect), which only the XMLHttpRequest itself knows, so the
 * request object Inertia creates is kept for a moment (created in the same tick, so nothing else can take its place).
 */
type Sent = { response: Promise<HttpResponse>; xhr: XMLHttpRequest | null };

export class BusyRetryHttpClient extends XhrHttpClient {
    protected override async doRequest(config: HttpRequestConfig): Promise<HttpResponse> {
        let current = config;
        for (let attempt = 0; ; attempt++) {
            const sent = this.sendWatched(current);
            try {
                return await sent.response;
            } catch (error) {
                const wait = BUSY_WAITS_MS[attempt];
                if (wait === undefined || !(error instanceof HttpResponseError) || !sent.xhr) throw error;
                const step = nextBusyStep({
                    method: current.method,
                    requestedUrl: new URL(current.url, location.href).href,
                    finalUrl: sent.xhr.responseURL,
                    status: error.response.status,
                    body: error.response.data,
                });
                if (step === 'stop') throw error;
                if (step === 'follow') current = { method: 'get', url: sent.xhr.responseURL, headers: current.headers, signal: current.signal };
                await pause(wait);
            }
        }
    }

    private sendWatched(config: HttpRequestConfig): Sent {
        const Real = window.XMLHttpRequest;
        const sent: Sent = { response: Promise.resolve() as unknown as Promise<HttpResponse>, xhr: null };
        window.XMLHttpRequest = function Watched() {
            sent.xhr = new Real();
            return sent.xhr;
        } as unknown as typeof XMLHttpRequest;
        try {
            sent.response = super.doRequest(config);
        } finally {
            window.XMLHttpRequest = Real;
        }
        return sent;
    }
}
