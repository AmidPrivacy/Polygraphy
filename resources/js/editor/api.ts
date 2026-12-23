import type { AiAllowance, Asset, Design, Layout, Product } from './types';

// Anonymous visitors are identified by this token (App\Http\Middleware\ResolveSessionToken):
// the server issues one on the first response; we keep it so designs and uploads stay ours.
const TOKEN_HEADER = 'X-Session-Token';
const TOKEN_KEY = 'polygraphy.session_token';

export class ApiError extends Error {
    constructor(
        public readonly status: number,
        message: string,
        public readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
    }

    /** The first few validation messages, for a toast. */
    details(limit = 3): string[] {
        return Object.values(this.errors).flat().slice(0, limit);
    }
}

async function request<T>(
    method: string,
    url: string,
    body?: object | FormData,
    /** Lets the request finish after the page is closed (bodies up to 64 KB). */
    keepalive = false,
): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    const token = localStorage.getItem(TOKEN_KEY);
    if (token) {
        headers[TOKEN_HEADER] = token;
    }
    // Session-authenticated routes (AI generation) check Laravel's CSRF token.
    const xsrf = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1];
    if (xsrf) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf);
    }
    if (body !== undefined && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
    }

    const response = await fetch(url, {
        method,
        headers,
        keepalive,
        body: body instanceof FormData ? body : body && JSON.stringify(body),
    });

    const issued = response.headers.get(TOKEN_HEADER);
    if (issued) {
        localStorage.setItem(TOKEN_KEY, issued);
    }

    const json: unknown = await response.json().catch(() => null);

    if (!response.ok) {
        const data = (json ?? {}) as {
            message?: string;
            errors?: Record<string, string[]>;
        };
        throw new ApiError(
            response.status,
            data.message ?? response.statusText,
            data.errors,
        );
    }

    return json as T;
}

interface Wrapped<T> {
    data: T;
}

export interface GenerateResult {
    design: Design;
    usedFallback: boolean;
    allowance: AiAllowance | null;
}

export const api = {
    products: async () =>
        (await request<Wrapped<Product[]>>('GET', '/api/products')).data,

    assets: async () =>
        (await request<Wrapped<Asset[]>>('GET', '/api/assets')).data,

    uploadAsset: async (file: File) => {
        const form = new FormData();
        form.append('file', file);

        return (await request<Wrapped<Asset>>('POST', '/api/assets', form))
            .data;
    },

    deleteAsset: async (assetCode: string) => {
        await request<void>('DELETE', `/api/assets/${assetCode}`);
    },

    design: async (id: number) =>
        (await request<Wrapped<Design>>('GET', `/api/designs/${id}`)).data,

    createDesign: async (
        productId: number,
        sides: 'single' | 'double',
        title?: string,
    ) =>
        (
            await request<Wrapped<Design>>('POST', '/api/designs', {
                product_id: productId,
                sides,
                ...(title ? { title } : {}),
            })
        ).data,

    /** Free: no AI tokens are spent. */
    saveLocal: async (
        id: number,
        layout: Layout,
        title: string,
        keepalive = false,
    ) =>
        (
            await request<Wrapped<Design>>(
                'PUT',
                `/api/designs/${id}/local`,
                { layout_json: layout, title },
                keepalive,
            )
        ).data,

    generateAi: async (
        input: {
            prompt: string;
            asset_codes?: string[];
            model?: 'haiku' | 'sonnet' | 'opus';
        } & (
            | { design_id: number }
            | { product_id: number; sides: 'single' | 'double' }
        ),
    ): Promise<GenerateResult> => {
        const res = await request<
            Wrapped<Design> & {
                meta?: {
                    used_fallback?: boolean;
                    ai_generations?: AiAllowance;
                };
            }
        >('POST', '/api/designs/generate-ai', input);

        return {
            design: res.data,
            usedFallback: res.meta?.used_fallback ?? false,
            allowance: res.meta?.ai_generations ?? null,
        };
    },

    extractHtmlLayout: async (designId: number, elements: any[], page: string) =>
        (
            await request<Wrapped<{ page: any }>>(
                'POST',
                `/api/designs/${designId}/extract-html`,
                { elements, page },
            )
        ).data,
};
