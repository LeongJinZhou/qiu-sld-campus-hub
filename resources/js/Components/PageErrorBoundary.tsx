import { url } from '@/lib/url';
import { router } from '@inertiajs/react';
import { Component, type ErrorInfo, type ReactNode } from 'react';

/** A page's code failed to download (an old copy after an update, or a dropped connection). */
const isLoadError = (error: Error): boolean => /dynamically imported module|Importing a module script failed|Loading chunk|Failed to fetch/i.test(error.message);

interface State {
    error: Error | null;
}

/**
 * Catches a page that crashes while drawing, so the screen is never left black: a card says what happened and
 * offers Reload and the home page. (A page whose code failed to download has already reloaded once in app.tsx.)
 */
class PageErrorBoundary extends Component<{ children: ReactNode }, State> {
    state: State = { error: null };

    private stopListening: (() => void) | null = null;

    static getDerivedStateFromError(error: Error): State {
        return { error };
    }

    /** The next visit clears the card, so one broken page does not block the others. */
    componentDidMount(): void {
        this.stopListening = router.on('navigate', () => {
            if (this.state.error) this.setState({ error: null });
        });
    }

    componentWillUnmount(): void {
        this.stopListening?.();
    }

    componentDidCatch(error: Error, info: ErrorInfo): void {
        console.error('Page error', error, info.componentStack);
    }

    render(): ReactNode {
        const { error } = this.state;
        if (!error) return this.props.children;

        return (
            <main className="grid min-h-dvh place-items-center bg-surface-muted p-6 text-ink">
                <section role="alert" className="grid max-w-md gap-4 rounded-card border border-line bg-surface p-6 shadow-card">
                    <h1 className="text-lg font-semibold">This page hit a problem</h1>
                    <p className="text-sm text-ink-muted">
                        {isLoadError(error) ? 'Part of the page could not be downloaded. Reload to get the latest version.' : 'Nothing you did caused this. Reload the page; if it happens again, send a screenshot of this box to SLD.'}
                    </p>
                    <p className="break-words rounded-control bg-surface-muted px-3 py-2 font-mono text-xs text-ink-muted">{error.message.slice(0, 300)}</p>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => window.location.reload()}
                            className="rounded-control bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        >
                            Reload
                        </button>
                        <a
                            href={url('/feed')}
                            className="rounded-control border border-line px-4 py-2 text-sm font-semibold transition hover:border-primary hover:text-primary active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        >
                            Go to the home page
                        </a>
                    </div>
                </section>
            </main>
        );
    }
}

export default PageErrorBoundary;
