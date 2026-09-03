export class ApiError extends Error {
    constructor(message, { status, data } = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.data = data;
        this.errors = data?.errors ?? {};
    }
}

function isFormData(body) {
    return typeof FormData !== 'undefined' && body instanceof FormData;
}

async function parseResponse(response) {
    if (response.status === 204) return null;
    const contentType = response.headers.get('content-type') ?? '';
    return contentType.includes('application/json') ? response.json() : response.text();
}

export async function request(path, options = {}) {
    const headers = new Headers(options.headers);
    const body = options.body;
    headers.set('Accept', 'application/json');
    if (body !== undefined && !isFormData(body) && !headers.has('Content-Type')) headers.set('Content-Type', 'application/json');

    const response = await fetch(path, {
        ...options,
        headers,
        credentials: 'same-origin',
        body: body !== undefined && !isFormData(body) && typeof body !== 'string' ? JSON.stringify(body) : body,
    });
    const data = await parseResponse(response);

    if (!response.ok) {
        const message = typeof data === 'object' && data?.message ? data.message : 'APIリクエストに失敗しました。';
        throw new ApiError(message, { status: response.status, data });
    }
    return data;
}

export const apiClient = {
    get: (path, options = {}) => request(path, { ...options, method: 'GET' }),
    post: (path, body, options = {}) => request(path, { ...options, method: 'POST', body }),
    put: (path, body, options = {}) => request(path, { ...options, method: 'PUT', body }),
    patch: (path, body, options = {}) => request(path, { ...options, method: 'PATCH', body }),
    delete: (path, options = {}) => request(path, { ...options, method: 'DELETE' }),
};
